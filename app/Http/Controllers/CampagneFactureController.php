<?php

namespace App\Http\Controllers;

use App\Enums\TypePrestation;
use App\Models\Campagne;
use App\Models\CampagneFacture;
use App\Models\Centre;
use App\Models\Facture;
use App\Models\Prestation;
use App\Models\RendezVous;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
/**
 * @permission_category Gestion des campagnes facturées
 * @permission_module Gestion des prestations
 * @permission_module Gestion du laboratoire
 */
class CampagneFactureController extends Controller
{
    /**
     * Display a listing of the resource.
     * @permission CampagneFactureController::index
     * @permission_desc Afficher la liste des campagnes facturées
     */
    public function index(Request $request)
    {
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);

        $query = CampagneFacture::with([
            'campagne',
            'creator',
            'updater',
            'centre',
            'patient',
            'consultant',

        ])
            ->where('centre_id', $request->header('centre'));

        if ($request->filled('status')) $query->where('status', $request->status);
        if ($request->filled('patient_id')) $query->where('patient_id', $request->patient_id);
        if ($request->filled('consultant_id')) $query->where('consultant_id', $request->consultant_id);
        if ($request->filled('campagne_id')) $query->where('campagne_id', $request->campagne_id);

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $start = \Illuminate\Support\Carbon::parse($request->start_date)->startOfDay();
            $end = Carbon::parse($request->end_date)->endOfDay();

            $query->whereBetween('created_at', [$start, $end]);
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%$search%")
                    ->orWhere('amount', 'like', "%$search%")
                    ->orWhere('status', 'like', "%$search%");
            });
        }

        // Exécution de la requête avec pagination
        $data = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        // Retour de la réponse JSON
        return response()->json([
            'data' => $data->items(),
            'current_page' => $data->currentPage(),
            'last_page' => $data->lastPage(),
            'total' => $data->total(),
        ]);

    }

    private function createRendezVous(array $data)
    {
        return RendezVous::create([
            'created_by'            => $data['created_by'],
            'updated_by'            => $data['updated_by'],
            'client_id'             => $data['client_id'],
            'consultant_id'         => $data['consultant_id'],
            'dateheure_rdv'         => $data['dateheure_rdv'],
            'details'               => $data['details'] ?? null,
            'nombre_jour_validite'  => $data['nombre_jour_validite'] ?? 1,
            'duration'              => $data['duration'] ?? 30,
            'type'                  => $data['type'],
            'prestation_id'  => $data['prestation_id'],
        ]);
    }

    /**
     * Display a listing of the resource.
     * @permission CampagneFactureController::store
     * @permission_desc Facturer une campagne
     */

    public function store(Request $request)
    {
        $auth     = auth()->user();
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => "Vous devez vous connecter à un centre !"
            ], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'campagne_id'      => 'required|exists:campagnes,id',
            'patient_id'       => 'required|exists:clients,id',
            'payable_by'       => 'nullable|exists:clients,id',
            'type_visite'      => ['nullable', 'string', Rule::in(['medical', 'systematic', 'hiring'])],
            'consultant_id'    => 'nullable|exists:consultants,id',
            'status'           => 'nullable|in:pending,paid,cancelled',
            'billing_date'     => 'nullable|date',
            'facturation_date' => 'nullable|date',
        ]);

        $centre   = Centre::findOrFail($centreId);
        $campagne = Campagne::with('elements')->findOrFail($validated['campagne_id']);

        if (now()->endOfDay()->greaterThan(Carbon::parse($campagne->end_date)->endOfDay())) {
            return response()->json([
                'message' => 'La campagne est expirée ou inactive. Facturation bloquée.'
            ], 400);
        }

        $payableBy = $validated['payable_by'] ?? null;
        $regulated = !empty($payableBy) ? 1 : 5;
        $amount    = (float) ($campagne->price ?? 0);

        try {
            return DB::transaction(function () use (
                $auth,
                $centreId,
                $centre,
                $campagne,
                $validated,
                $payableBy,
                $regulated,
                $amount,
            ) {
                $existingFacture = Facture::where('centre_id', $centreId)
                    ->where('type', 2)
                    ->where('state', '!=', 0)
                    ->whereHas('prestation', function ($q) use ($validated) {
                        $q->where('client_id', $validated['patient_id'])
                            ->where('campagne_id', $validated['campagne_id']);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($existingFacture) {
                    return response()->json([
                        'message' => 'Une facture existe déjà pour ce patient sur cette campagne.',
                        'facture' => $existingFacture->load('prestation'),
                    ], 409);
                }

                $prestation = Prestation::create([
                    'created_by'         => $auth->id,
                    'updated_by'         => $auth->id,
                    'client_id'          => $validated['patient_id'],
                    'payable_by'         => $payableBy,
                    'regulated'          => $regulated,
                    'type_visite'        => $validated['type_visite'] ?? null,
                    'consultant_id'      => $validated['consultant_id'] ?? null,
                    'centre_id'          => $centreId,
                    'type'               => TypePrestation::CAMPAGNE->value,
                    'programmation_date' => now(),
                    'campagne_id'        => $validated['campagne_id'],
                    'is_campagne'        => true,
                    'state'               => 1,
                ]);

                $nextSequence = (Facture::where('centre_id', $centreId)
                        ->whereYear('date_fact', now()->year)
                        ->lockForUpdate()
                        ->max('sequence') ?? 0) + 1;

                Facture::create([
                    'code'          => $centre->reference . now()->format('Ymd') . Str::upper(Str::random(7)),
                    'prestation_id' => $prestation->id,
                    'created_by'    => $auth->id,
                    'updated_by'    => $auth->id,
                    'date_fact'     => $validated['facturation_date'] ?? now(),
                    'amount'        => $amount,
                    'amount_remise' => 0,
                    'type'          => 2,
                    'state'        => 2,
                    'amount_pc'     => 0,
                    'amount_client' => $amount,
                    'centre_id'     => $centreId,
                    'sequence'      => $nextSequence,
                ]);

                CampagneFacture::create([
                    'code'          => $centre->reference . now()->format('Ymd') . Str::upper(Str::random(7)),
                    'prestation_id' => $prestation->id,
                    'campagne_id'   => $campagne->id,
                    'patient_id'    => $validated['patient_id'],
                    'consultant_id' => $validated['consultant_id'],
                    'centre_id'     => $centreId,
                    'amount'        => $campagne->price,
                    'type'          => 2,
                    'date_fact'     => now(),
                    'created_by'    => $auth->id,
                    'updated_by'    => $auth->id,
                    'status'        => $validated['status'] ?? 'pending',
                    'facturation_date' => $validated['facturation_date'] ?? now(),
                    'billing_date'   => $validated['billing_date'] ?? now(),
                ]);

                foreach ($campagne->elements as $element) {
                    if ($element->type === 'examens') {
                        $exists = $prestation->examens()
                            ->where('examens.id', $element->element_id)
                            ->exists();

                        $pivotData = [
                            'quantity'        => 1,
                            'pu'              => $element->price ?? $campagne->price,
                            'b'               => $element->b ?? null,
                            'remise'          => 0,
                            'amount_regulate' => 0,
                            'prelevements'    => [],
                            'created_at'      => now(),
                            'updated_at'      => now(),
                        ];

                        $exists
                            ? $prestation->examens()->updateExistingPivot($element->element_id, $pivotData)
                            : $prestation->examens()->attach($element->element_id, $pivotData);
                    } elseif ($element->type === 'consultations') {
                        $prestation->consultations()->syncWithoutDetaching([
                            $element->element_id => [
                                'quantity'   => 1,
                                'pu'         => $element->price ?? $campagne->price,
                                'remise'     => 0,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ],
                        ]);

                        $this->createRendezVous([
                            'created_by'    => $auth->id,
                            'updated_by'    => $auth->id,
                            'client_id'     => $validated['patient_id'],
                            'consultant_id' => $validated['consultant_id'] ?? null,
                            'dateheure_rdv' => now(),
                            'details'       => 'Rendez-vous consultation (campagne)',
                            'type'          => 'Facturé',
                            'prestation_id' => $prestation->id,
                        ]);
                    } elseif ($element->type === 'actes') {
                        $prestation->actes()->syncWithoutDetaching([
                            $element->element_id => [
                                'quantity'   => 1,
                                'pu'         => $element->price ?? $campagne->price,
                                'remise'     => 0,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ],
                        ]);

                        $this->createRendezVous([
                            'created_by'    => $auth->id,
                            'updated_by'    => $auth->id,
                            'client_id'     => $validated['patient_id'],
                            'consultant_id' => $validated['consultant_id'] ?? null,
                            'dateheure_rdv' => now(),
                            'details'       => 'Rendez-vous acte (campagne)',
                            'type'          => 'Facturé',
                            'prestation_id' => $prestation->id,
                        ]);
                    }
                }

                return response()->json([
                    'message'    => "Facture et prestation de campagne créées avec succès",
                    'facture'    => $facture->load('prestation'),
                    'prestation' => $prestation->load(['examens', 'consultations', 'actes']),
                ], 201);
            });
        } catch (\Throwable $e) {
            return response()->json([
                'message' => "Erreur lors de la création de la campagne.",
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission CampagneFactureController::update
     * @permission_desc Modifier une campagne facturée
     */
    public function update(Request $request, $id)
    {
        $auth     = auth()->user();
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => "Vous devez vous connecter à un centre !"
            ], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'campagne_id'      => 'sometimes|required|exists:campagnes,id',
            'patient_id'       => 'sometimes|required|exists:clients,id',
            'payable_by'       => 'nullable|exists:clients,id',
            'type_visite'      => ['nullable', 'string', Rule::in(['medical', 'systematic', 'hiring'])],
            'consultant_id'    => 'nullable|exists:consultants,id',
            'status'           => 'nullable|in:pending,paid,cancelled',
            'state'            => 'nullable|integer',
            'billing_date'     => 'nullable|date',
            'facturation_date' => 'nullable|date',
        ]);

        try {
            return DB::transaction(function () use ($request, $id, $auth, $centreId, $validated) {
                $facture = Facture::where('centre_id', $centreId)
                    ->where('type', 2)
                    ->lockForUpdate()
                    ->findOrFail($id);

                $prestation = Prestation::where('centre_id', $centreId)
                    ->lockForUpdate()
                    ->findOrFail($facture->prestation_id);

                $campagneId = $validated['campagne_id'] ?? $prestation->campagne_id;
                $campagne   = Campagne::with('elements')->findOrFail($campagneId);

                if (
                    isset($validated['campagne_id']) &&
                    now()->endOfDay()->greaterThan(Carbon::parse($campagne->end_date)->endOfDay())
                ) {
                    return response()->json([
                        'message' => 'La campagne est expirée ou inactive. Mise à jour bloquée.'
                    ], 400);
                }

                $patientId    = $validated['patient_id'] ?? $prestation->client_id;
                $consultantId = array_key_exists('consultant_id', $validated)
                    ? $validated['consultant_id']
                    : $prestation->consultant_id;

                $payableBy = array_key_exists('payable_by', $validated)
                    ? $validated['payable_by']
                    : $prestation->payable_by;

                $regulated = !empty($payableBy) ? 1 : 5;

                $typeVisite = array_key_exists('type_visite', $validated)
                    ? $validated['type_visite']
                    : $prestation->type_visite;

                $amount = (float) ($campagne->price ?? $facture->amount ?? 0);

                $prestation->update([
                    'updated_by'    => $auth->id,
                    'client_id'     => $patientId,
                    'payable_by'    => $payableBy,
                    'regulated'     => $regulated,
                    'type_visite'   => $typeVisite,
                    'consultant_id' => $consultantId,
                    'campagne_id'   => $campagne->id,
                    'is_campagne'   => true,
                ]);

                $factureData = [
                    'updated_by'    => $auth->id,
                    'date_fact'     => $validated['facturation_date'] ?? $facture->date_fact,
                    'amount'        => $amount,
                    'amount_pc'     => $facture->amount_pc ?? 0,
                    'amount_client' => $amount,
                ];

                if (array_key_exists('state', $validated)) {
                    $factureData['state'] = $validated['state'];
                }

                $facture->update($factureData);

                if (isset($validated['campagne_id'])) {
                    $examenSync = [];
                    $consultationSync = [];
                    $acteSync = [];

                    foreach ($campagne->elements as $element) {
                        if ($element->type === 'examens') {
                            $examenSync[$element->element_id] = [
                                'quantity'        => 1,
                                'pu'              => $element->price ?? $campagne->price,
                                'b'               => $element->b ?? null,
                                'remise'          => 0,
                                'amount_regulate' => 0,
                                'prelevements'    => json_encode([]),
                                'updated_at'      => now(),
                            ];
                        } elseif ($element->type === 'consultations') {
                            $consultationSync[$element->element_id] = [
                                'quantity'   => 1,
                                'pu'         => $element->price ?? $campagne->price,
                                'remise'     => 0,
                                'updated_at' => now(),
                            ];
                        } elseif ($element->type === 'actes') {
                            $acteSync[$element->element_id] = [
                                'quantity'   => 1,
                                'pu'         => $element->price ?? $campagne->price,
                                'remise'     => 0,
                                'updated_at' => now(),
                            ];
                        }
                    }

                    $prestation->examens()->sync($examenSync);
                    $prestation->consultations()->sync($consultationSync);
                    $prestation->actes()->sync($acteSync);
                }

                return response()->json([
                    'message'    => "Facture et prestation de campagne mises à jour avec succès",
                    'facture'    => $facture->fresh()->load('prestation'),
                    'prestation' => $prestation->fresh()->load(['examens', 'consultations', 'actes']),
                ], 200);
            });
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => "Facture ou prestation introuvable pour ce centre.",
            ], 404);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => "Erreur lors de la mise à jour de la facturation de campagne.",
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        $facture_campagne = CampagneFacture::with([
            'campagne.elements',
            'patient.sexe',
            'consultant',
            'centre'
        ])->findOrFail($id);

        return response()->json([
            'facture_campagne' => $facture_campagne
        ]);
    }



    /**
     * Display a listing of the resource.
     * @permission CampagneFactureController::destroy
     * @permission_desc Supprimer une campagne facturée
     */
    public function destroy($id)
    {
        $auth = auth()->user();
    }






    //
}
