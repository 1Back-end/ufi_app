<?php

namespace App\Http\Controllers;

use App\Enums\DayOfWeek;
use App\Exports\AssureurExport;
use App\Exports\ClientsExport;
use App\Exports\ConsultantExportSearch;
use App\Imports\ClasseMaladieImport;
use App\Imports\MedecinImport;
use App\Imports\PescripteursImport;
use App\Models\Acte;
use App\Models\ActeConsultant;
use App\Models\CampagneFacture;
use App\Models\Centre;
use App\Models\ConsultantDisponibilite;
use App\Models\ConsultantDuplicatesArchive;
use App\Models\ConsultantTypeActe;
use App\Models\Consultation;
use App\Models\ConventionAssocie;
use App\Models\PatientArchive;
use App\Models\Prestation;
use App\Models\PriseEnCharge;
use App\Models\Proforma;
use App\Models\RendezVous;
use App\Models\ResultatExamenCampagneFacture;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Consultant;
use App\Models\Titre;
use App\Exports\ConsultantsExport;
use App\Enums\StatusConsultEnum;
use App\Enums\TelWhatsAppEnum;
use App\Enums\TypeConsultEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Enum;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;
/**
 * @permission_category Gestion des consultants
 * @permission_module Gestion des prestations
 * @permission_module Gestion du laboratoire
 */
class ConsultantController extends Controller
{

    /**
     * @permission ConsultantController::index
     * @permission_desc Afficher la liste des consultants
     */
    public function index(Request $request)
    {
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);

        $consultants = Consultant::with([
            'hopital',
            'serviceHopital',
            'titre',
            'disponibilites',
            'user',
            'creator',
            'updater',
            'prestations',
            'specialite',
            'typeActes'
        ]);
        if ($request->filled('type')) {
            $consultants->where('type', $request->type);
        }
        if ($request->filled('status')) {
            $consultants->where('status', $request->status);
        }
        if ($request->filled('code_hopi')) {
            $consultants->where('code_hopi', $request->code_hopi);
        }
        if ($request->filled('code_service_hopi')) {
            $consultants->where('code_service_hopi', $request->code_service_hopi);
        }
        if ($request->filled('code_specialite')) {
            $consultants->where('code_specialite', $request->code_specialite);
        }
        if ($request->filled('code_titre')) {
            $consultants->where('code_titre', $request->code_specialite);
        }

        $consultants->when($request->input('search'), function ($query) use ($request) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {

                $q->where('ref', 'like', "%$search%")
                    ->orWhere('nom', 'like', "%$search%")
                    ->orWhere('prenom', 'like', "%$search%")
                    ->orWhere('nomcomplet', 'like', "%$search%")
                    ->orWhere('tel', 'like', "%$search%")
                    ->orWhere('tel1', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%")
                    ->orWhere('type', 'like', "%$search%")
                    ->orWhere('status', 'like', "%$search%")
                    ->orWhere('id', 'like', "%$search%");


                $q->orWhereHas('specialite', function ($qq) use ($search) {
                    $qq->where('nom_specialite', 'like', "%$search%")
                        ->orWhere('id', 'like', "%$search%");
                });


                $q->orWhereHas('titre', function ($qq) use ($search) {
                    $qq->where('nom_titre', 'like', "%$search%")
                        ->orWhere('abbreviation_titre', 'like', "%$search%")
                        ->orWhere('id', 'like', "%$search%");
                });

                $q->orWhereHas('hopital', function ($qq) use ($search) {
                    $qq->where('nom_hopi', 'like', "%$search%")
                        ->orWhere('Abbreviation_hopi', 'like', "%$search%")
                        ->orWhere('addresse_hopi', 'like', "%$search%")
                        ->orWhere('id', 'like', "%$search%");
                });

                $q->orWhereHas('user', function ($qq) use ($search) {
                    $qq->where('login', 'like', "%$search%")
                        ->orWhere('email', 'like', "%$search%")
                        ->orWhere('nom_utilisateur', 'like', "%$search%")
                        ->orWhere('prenom', 'like', "%$search%");
                });

            });
        });

        $consultants = $consultants->orderBy('nomcomplet', 'asc')
            ->paginate(
                perPage: $perPage,
                page: $page
            );

        return response()->json([
                'data' => $consultants->items(),
                'current_page' => $consultants->currentPage(),
                'last_page' => $consultants->lastPage(),
                'total' => $consultants->total(),
        ]);
    }


    /**
     * @permission ConsultantController::updateStatus
     * @permission_desc Mettre à jour le statut d'un consultant (Activer/Désactiver/Archiver)
     */
    public function updateStatus(Request $request, $id)
    {
        $consultant = Consultant::findOrFail($id);

        $request->validate([
            'is_active'   => 'sometimes|boolean',
            'is_archived' => 'sometimes|boolean',
        ]);

        if ($request->has('is_active')) {
            $consultant->is_active = $request->input('is_active');
        }

        if ($request->has('is_archived')) {
            $consultant->is_archived = $request->input('is_archived');
        }

        $consultant->save();

        return response()->json([
            'message' => 'Statut mis à jour avec succès.',
            'consultant' => $consultant
        ], 200);
    }

    /**
     * @permission ConsultantController::show
     * @permission_desc Afficher les détails d'un consultant
     */
    public function show(string $id)
    {
        $consultant = Consultant::with([
            'hopital',
            'serviceHopital',
            'titre',
            'disponibilites',
            'user',
            'creator',
            'updater',
            'prestations.prestationType',
            'specialite',
            'typeActes'
            ])
            ->findOrFail($id);
        return response()->json($consultant);
    }

    /**
     * @permission ConsultantController::export
     * @permission_desc Exporter la liste des consultants en excel
     */
    public function export()
    {
        $fileName = 'LISTE-DES-CONSULTANTS-' . Carbon::now()->format('Y-m-d_H-i-s') . '.xlsx';
        Excel::store(new ConsultantsExport(), $fileName, 'exportconsultants');
        return response()->json([
            "message" => "Exportation des données effectuée avec succès",
            "filename" => $fileName,
            "url" => Storage::disk('exportconsultants')->url($fileName)
        ]);
    }
    /**
     * @permission ConsultantController::store_commisions
     * @permission_desc Activer le calcul des commissions d'un consultant
     */
    public function store_commisions(Request $request)
    {

    }

    /**
     * @permission ConsultantController::store
     * @permission_desc Enregistrer un consultant
     */
    public function store(Request $request)
    {
        try {
            $auth = auth()->user();

            $data = $request->validate([
                'code_hopi' => 'required|exists:consultants_hospitals,id',
                'code_service_hopi' => 'required|exists:consultants_service_hospitals,id',
                'code_specialite' => 'required|exists:consultant_specialties,id',
                'code_titre' => 'required|exists:consultant_titles,id',

                'nom' => 'required|string',
                'prenom' => 'nullable|string',

                'order_number' => 'nullable|string|unique:consultants,order_number',

                'tel' => 'required|string|unique:consultants,tel',
                'tel1' => 'nullable|string|unique:consultants,tel1',
                'email' => 'nullable|email|unique:consultants,email',

                'type' => ['required', new Enum(TypeConsultEnum::class)],

                'TelWhatsApp' => 'nullable|boolean',
                'is_used_commission' => 'nullable|boolean',
                'commission_assigned_only' => 'nullable|boolean',

                'type_acte_ids' => 'nullable|array',
                'type_acte_ids.*' => 'integer|exists:type_actes,id',

                'jours' => 'nullable|array',
            ]);

            $titre = Titre::find($data['code_titre']);
            if (!$titre) {
                return response()->json([
                    'message' => 'Titre introuvable',
                ], 404);
            }

            $isUsedCommission = $request->boolean('is_used_commission');
            $commissionAssignedOnly = $isUsedCommission && $request->boolean('commission_assigned_only');
            $typeActeIds = $commissionAssignedOnly
                ? array_values(array_unique(array_map('intval', $data['type_acte_ids'] ?? [])))
                : [];

            $joursMap = [
                'Lundi' => 1,
                'Mardi' => 2,
                'Mercredi' => 3,
                'Jeudi' => 4,
                'Vendredi' => 5,
                'Samedi' => 6,
                'Dimanche' => 7,
            ];

            $result = DB::transaction(function () use (
                $data,
                $request,
                $auth,
                $titre,
                $isUsedCommission,
                $commissionAssignedOnly,
                $typeActeIds,
                $joursMap
            ) {
                $nomcomplet = trim(
                    $titre->nom_titre . ' ' . $data['nom'] . ' ' . ($data['prenom'] ?? '')
                );

                $consultant = Consultant::create([
                    'code_hopi' => $data['code_hopi'],
                    'code_service_hopi' => $data['code_service_hopi'],
                    'code_specialite' => $data['code_specialite'],
                    'code_titre' => $data['code_titre'],
                    'nom' => $data['nom'],
                    'prenom' => $data['prenom'] ?? null,
                    'nomcomplet' => $nomcomplet,
                    'order_number' => $data['order_number'] ?? null,
                    'tel' => $data['tel'],
                    'tel1' => $data['tel1'] ?? null,
                    'email' => $data['email'] ?? null,
                    'type' => $data['type'],
                    'TelWhatsApp' => $request->boolean('TelWhatsApp'),
                    'is_used_commission' => $isUsedCommission,
                    'commission_assigned_only' => $commissionAssignedOnly,
                    'created_by' => $auth->id,
                    'updated_by' => $auth->id,
                ]);

                if (
                    ($data['type'] === TypeConsultEnum::INTERNE->value || $data['type'] === TypeConsultEnum::SUR_RENDEZ_VOUS->value)
                    && !empty($request->jours)
                ) {
                    foreach ($request->jours as $jourNom => $plages) {
                        $jourInt = $joursMap[$jourNom] ?? null;
                        if (!$jourInt || !is_array($plages)) {
                            continue;
                        }

                        foreach ($plages as $plage) {
                            if (empty($plage['heure_debut']) || empty($plage['heure_fin'])) {
                                continue;
                            }

                            ConsultantDisponibilite::create([
                                'consultant_id' => $consultant->id,
                                'jour' => $jourInt,
                                'heure_debut' => $plage['heure_debut'],
                                'heure_fin' => $plage['heure_fin'],
                                'created_by' => $auth->id,
                                'updated_by' => $auth->id,
                            ]);
                        }
                    }
                }

                $updatedActesCount = 0;

                if ($commissionAssignedOnly && !empty($typeActeIds)) {
                    $now = now();

                    // 1. Pivot consultant_type_acte (périmètre par catégorie)
                    $pivotRows = array_map(fn (int $typeActeId) => [
                        'consultant_id' => $consultant->id,
                        'type_acte_id' => $typeActeId,
                        'created_by' => $auth->id,
                        'updated_by' => $auth->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $typeActeIds);

                    ConsultantTypeActe::upsert(
                        $pivotRows,
                        ['consultant_id', 'type_acte_id'],
                        ['updated_by', 'updated_at', 'deleted_at']
                    );

                    ConsultantTypeActe::withTrashed()
                        ->where('consultant_id', $consultant->id)
                        ->whereIn('type_acte_id', $typeActeIds)
                        ->update([
                            'deleted_at' => null,
                            'updated_by' => $auth->id,
                            'updated_at' => $now,
                        ]);

                    // 2. Actes des catégories sélectionnées : activer commission + lier via acte_consultant
                    $acteIds = Acte::whereIn('type_acte_id', $typeActeIds)->pluck('id');

                    if ($acteIds->isNotEmpty()) {
                        Acte::whereIn('id', $acteIds)->update([
                            'is_used_for_commission' => true,
                            'updated_by' => $auth->id,
                            'updated_at' => $now,
                        ]);

                        $acteConsultantRows = $acteIds->map(fn ($acteId) => [
                            'acte_id' => $acteId,
                            'consultant_id' => $consultant->id,
                            'created_by' => $auth->id,
                            'updated_by' => $auth->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ])->all();

                        ActeConsultant::upsert(
                            $acteConsultantRows,
                            ['acte_id', 'consultant_id'],
                            ['updated_by', 'updated_at']
                        );

                        $updatedActesCount = count($acteConsultantRows);
                    }
                }

                return [
                    'consultant' => $consultant->load('disponibilites'),
                    'updated_actes_count' => $updatedActesCount,
                ];
            });

            return response()->json([
                'message' => 'Consultant et disponibilités enregistrés avec succès.',
                'consultant' => $result['consultant'],
                'updated_actes_count' => $result['updated_actes_count'],
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation des données.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Une erreur technique est survenue lors de l’enregistrement.',
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    /**
     * Display a listing of the resource.
     * @permission ConsultantController::update
     * @permission_desc Modifier un consultant
     */
    public function update(Request $request, $id)
    {
        try {
            $auth = auth()->user();

            $consultant = Consultant::findOrFail($id);

            $data = $request->validate([
                'code_hopi' => 'required|exists:consultants_hospitals,id',
                'code_service_hopi' => 'required|exists:consultants_service_hospitals,id',
                'code_specialite' => 'required|exists:consultant_specialties,id',
                'code_titre' => 'required|exists:consultant_titles,id',

                'nom' => 'required|string',
                'prenom' => 'nullable|string',

                'order_number' => 'nullable|string|unique:consultants,order_number,' . $consultant->id,

                'tel' => 'required|string|unique:consultants,tel,' . $consultant->id,
                'tel1' => 'nullable|string|unique:consultants,tel1,' . $consultant->id,
                'email' => 'nullable|email|unique:consultants,email,' . $consultant->id,

                'type' => ['required', new Enum(TypeConsultEnum::class)],

                'TelWhatsApp' => 'nullable|boolean',
                'is_used_commission' => 'nullable|boolean',
                'commission_assigned_only' => 'nullable|boolean',

                'type_acte_ids' => 'nullable|array',
                'type_acte_ids.*' => 'integer|exists:type_actes,id',

                'jours' => 'nullable|array',
            ]);

            $titre = Titre::find($data['code_titre']);
            if (!$titre) {
                return response()->json([
                    'message' => 'Titre introuvable',
                ], 404);
            }

            $isUsedCommission = $request->boolean('is_used_commission');
            $commissionAssignedOnly = $isUsedCommission && $request->boolean('commission_assigned_only');
            $hasTypeActeIdsKey = $request->exists('type_acte_ids');
            $typeActeIds = $commissionAssignedOnly
                ? array_values(array_unique(array_map('intval', $data['type_acte_ids'] ?? [])))
                : [];

            $joursMap = [
                'Lundi' => 1,
                'Mardi' => 2,
                'Mercredi' => 3,
                'Jeudi' => 4,
                'Vendredi' => 5,
                'Samedi' => 6,
                'Dimanche' => 7,
            ];

            $result = DB::transaction(function () use (
                $consultant,
                $data,
                $request,
                $auth,
                $titre,
                $isUsedCommission,
                $commissionAssignedOnly,
                $hasTypeActeIdsKey,
                $typeActeIds,
                $joursMap
            ) {
                $nomcomplet = trim(
                    $titre->nom_titre . ' ' . $data['nom'] . ' ' . ($data['prenom'] ?? '')
                );

                $consultant->update([
                    'code_hopi' => $data['code_hopi'],
                    'code_service_hopi' => $data['code_service_hopi'],
                    'code_specialite' => $data['code_specialite'],
                    'code_titre' => $data['code_titre'],
                    'nom' => $data['nom'],
                    'prenom' => $data['prenom'] ?? null,
                    'nomcomplet' => $nomcomplet,
                    'order_number' => $data['order_number'] ?? null,
                    'tel' => $data['tel'],
                    'tel1' => $data['tel1'] ?? null,
                    'email' => $data['email'] ?? null,
                    'type' => $data['type'],
                    'TelWhatsApp' => $request->boolean('TelWhatsApp'),
                    'is_used_commission' => $isUsedCommission,
                    'commission_assigned_only' => $commissionAssignedOnly,
                    'updated_by' => $auth->id,
                ]);

                // Disponibilités
                ConsultantDisponibilite::where('consultant_id', $consultant->id)->delete();

                if (
                    ($data['type'] === TypeConsultEnum::INTERNE->value || $data['type'] === TypeConsultEnum::SUR_RENDEZ_VOUS->value)
                    && !empty($request->jours)
                ) {
                    foreach ($request->jours as $jourNom => $plages) {
                        $jourInt = $joursMap[$jourNom] ?? null;
                        if (!$jourInt || !is_array($plages)) {
                            continue;
                        }

                        foreach ($plages as $plage) {
                            if (empty($plage['heure_debut']) || empty($plage['heure_fin'])) {
                                continue;
                            }

                            ConsultantDisponibilite::create([
                                'consultant_id' => $consultant->id,
                                'jour' => $jourInt,
                                'heure_debut' => $plage['heure_debut'],
                                'heure_fin' => $plage['heure_fin'],
                                'created_by' => $auth->id,
                                'updated_by' => $auth->id,
                            ]);
                        }
                    }
                }

                $updatedActesCount = 0;
                $now = now();

                if ($commissionAssignedOnly) {
                    $existingQuery = ConsultantTypeActe::where('consultant_id', $consultant->id);

                    if (!empty($typeActeIds)) {
                        (clone $existingQuery)
                            ->whereNotIn('type_acte_id', $typeActeIds)
                            ->update([
                                'deleted_at' => $now,
                                'updated_by' => $auth->id,
                            ]);

                        $pivotRows = array_map(fn (int $typeActeId) => [
                            'consultant_id' => $consultant->id,
                            'type_acte_id' => $typeActeId,
                            'created_by' => $auth->id,
                            'updated_by' => $auth->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ], $typeActeIds);

                        ConsultantTypeActe::upsert(
                            $pivotRows,
                            ['consultant_id', 'type_acte_id'],
                            ['updated_by', 'updated_at', 'deleted_at']
                        );

                        ConsultantTypeActe::withTrashed()
                            ->where('consultant_id', $consultant->id)
                            ->whereIn('type_acte_id', $typeActeIds)
                            ->update([
                                'deleted_at' => null,
                                'updated_by' => $auth->id,
                                'updated_at' => $now,
                            ]);

                        $acteIds = Acte::whereIn('type_acte_id', $typeActeIds)->pluck('id');

                        if ($acteIds->isNotEmpty()) {
                            Acte::whereIn('id', $acteIds)->update([
                                'is_used_for_commission' => true,
                                'updated_by' => $auth->id,
                                'updated_at' => $now,
                            ]);

                            ActeConsultant::where('consultant_id', $consultant->id)
                                ->whereNotIn('acte_id', $acteIds)
                                ->delete();

                            $acteConsultantRows = $acteIds->map(fn ($acteId) => [
                                'acte_id' => $acteId,
                                'consultant_id' => $consultant->id,
                                'created_by' => $auth->id,
                                'updated_by' => $auth->id,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ])->all();

                            ActeConsultant::upsert(
                                $acteConsultantRows,
                                ['acte_id', 'consultant_id'],
                                ['updated_by', 'updated_at']
                            );

                            $updatedActesCount = count($acteConsultantRows);
                        } else {
                            ActeConsultant::where('consultant_id', $consultant->id)->delete();
                        }
                    } elseif ($hasTypeActeIdsKey) {
                        $existingQuery->update([
                            'deleted_at' => $now,
                            'updated_by' => $auth->id,
                        ]);

                        ActeConsultant::where('consultant_id', $consultant->id)->delete();
                    }
                } else {
                    ConsultantTypeActe::where('consultant_id', $consultant->id)
                        ->whereNull('deleted_at')
                        ->update([
                            'deleted_at' => $now,
                            'updated_by' => $auth->id,
                        ]);

                    ActeConsultant::where('consultant_id', $consultant->id)->delete();
                }

                return [
                    'consultant' => $consultant->load('disponibilites'),
                    'updated_actes_count' => $updatedActesCount,
                ];
            });

            return response()->json([
                'message' => 'Le profil du consultant a été mis à jour avec succès !',
                'consultant' => $result['consultant'],
                'updated_actes_count' => $result['updated_actes_count'],
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation des informations fournies.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Une erreur inattendue est survenue lors de la mise à jour du consultant.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }



    public function PlanningConsultant(Request $request)
    {
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Centre non fourni'
            ], 400);
        }
        try {
            DB::beginTransaction();

            $consultants = Consultant::with(['disponibilites','specialite','code_titre'])->orderBy('created_at', 'desc')->get();

            $centre = Centre::find($centreId);
            $media = $centre?->medias()->where('name', 'logo')->first();

            $data = [
                'logo' => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre' => $centre,
                'consultants' => $consultants,
            ];

            $fileName   = 'planning-consultants-' . now()->format('YmdHis') . '.pdf';
            $folderPath = 'storage/planning-consultants';
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            // Génération du PDF
            save_browser_shot_pdf(
                view: 'pdfs.planning-consultants.planning-consultants',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [10, 10, 10, 10]
            );

            DB::commit();

            if (!file_exists($filePath)) {
                return response()->json(['message' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            $pdfContent = file_get_contents($filePath);
            $base64 = base64_encode($pdfContent);

            return response()->json([
                'message'  => 'Planning téléchargé avec succès.',
                'data'     => $data,
                'base64'   => $base64,
                'url'      => $filePath,
                'filename' => $fileName,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erreur lors de la génération du planning.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission ConsultantController::getDuplicates
     * @permission_desc Afficher la liste des consultants en doublon
     */
    public function getDuplicates(Request $request)
    {
        $consultants = Consultant::with(['specialite', 'hopital', 'prestations','creator','updater'])
            ->get();

        if ($consultants->isEmpty()) {
            return response()->json(['data' => [], 'total_groupes' => 0]);
        }

        $items = $consultants->map(function ($c) {
            return [
                'model'          => $c,
                'key_nomcomplet' => $this->normalizeName($c->nomcomplet),
                'key_nom_prenom' => $this->normalizeName($c->nom . ' ' . $c->prenom),
            ];
        })->values();

        $count = $items->count();
        $parent = range(0, $count - 1);

        $find = function ($x) use (&$parent, &$find) {
            if ($parent[$x] !== $x) {
                $parent[$x] = $find($parent[$x]);
            }
            return $parent[$x];
        };

        $union = function ($a, $b) use (&$parent, $find) {
            $rootA = $find($a);
            $rootB = $find($b);
            if ($rootA !== $rootB) {
                $parent[$rootA] = $rootB;
            }
        };

        $buckets = [
            'nomcomplet' => [],
            'nom_prenom' => [],
        ];

        foreach ($items as $i => $item) {
            if (!empty($item['key_nomcomplet'])) {
                $buckets['nomcomplet'][$item['key_nomcomplet']][] = $i;
            }
            if (!empty($item['key_nom_prenom'])) {
                $buckets['nom_prenom'][$item['key_nom_prenom']][] = $i;
            }
        }

        foreach ($buckets as $bucketGroup) {
            foreach ($bucketGroup as $indices) {
                if (count($indices) < 2) {
                    continue;
                }
                $first = $indices[0];
                for ($k = 1; $k < count($indices); $k++) {
                    $union($first, $indices[$k]);
                }
            }
        }

        $groups = [];
        for ($i = 0; $i < $count; $i++) {
            $root = $find($i);
            $groups[$root][] = $items[$i]['model'];
        }

        $duplicates = [];
        foreach ($groups as $group) {
            if (count($group) > 1) {
                $groupName = $group[0]->nomcomplet ?? 'Groupe de doublons';
                if (isset($duplicates[$groupName])) {
                    $groupName .= ' (' . $group[0]->id . ')';
                }
                $duplicates[$groupName] = $group;
            }
        }

        return response()->json([
            'data'              => $duplicates,
            'total_groupes'     => count($duplicates),
            'total_consultants' => collect($duplicates)->sum(fn ($g) => count($g)),
        ]);
    }

    private function normalizeName(?string $value): string
    {
        if (!$value) {
            return '';
        }

        $value = $this->removeAccents($value);
        $value = mb_strtoupper(trim($value));
        $value = preg_replace('/\s+/', ' ', $value);

        $words = array_filter(explode(' ', $value));
        sort($words);

        return implode(' ', $words);
    }

    private function normalizePhone(?string $value): string
    {
        if (!$value) {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $value);

        if (strlen($digits) < 8) {
            return '';
        }

        return substr($digits, -9);
    }

    private function removeAccents(string $value): string
    {
        $unwanted = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ç' => 'C', 'Ñ' => 'N',
        ];

        return strtr($value, $unwanted);
    }


    /**
     * @return JsonResponse
     *
     * @permission ConsultantController::mergeConsultantDuplicates
     * @permission_desc Fusionner les fiches de consultants en doublons
     */
    public function mergeConsultantDuplicates(Request $request)
    {
        $request->validate([
            'master_id' => 'required|exists:consultants,id',
            'duplicate_ids' => 'required|array',
            'duplicate_ids.*' => 'exists:consultants,id|different:master_id',
        ]);

        $masterId = $request->input('master_id');
        $duplicateIds = $request->input('duplicate_ids');
        $userId = $request->user()?->id ?? 1;

        DB::beginTransaction();

        try {
            $masterConsultant = Consultant::findOrFail($masterId);

            $duplicates = Consultant::whereIn('id', $duplicateIds)->get();

            foreach ($duplicates as $duplicate) {
                ConsultantDuplicatesArchive::create([
                    'original_id' => $duplicate->id,
                    'reference' => $masterConsultant->reference ?? ('REF-' . $masterConsultant->id),
                    'nom' => $duplicate->nom ?? null,
                    'prenom' => $duplicate->prenom ?? null,
                    'telephone' => $duplicate->telephone ?? null,
                    'donnees_completes' => $duplicate->toArray(),
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            Prestation::withTrashed()->whereIn('consultant_id', $duplicateIds)
                ->update(['consultant_id' => $masterId]);

            CampagneFacture::withTrashed()->whereIn('consultant_id', $duplicateIds)
                ->update(['consultant_id' => $masterId]);

            RendezVous::withTrashed()->whereIn('consultant_id', $duplicateIds)
                ->update(['consultant_id' => $masterId]);

            ResultatExamenCampagneFacture::withTrashed()->whereIn('consultant_id', $duplicateIds)
                ->update(['consultant_id' => $masterId]);

            Consultant::whereIn('id', $duplicateIds)->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Fusion des consultants effectuée avec succès : doublons archivés avec la référence du maître et historiques réassignés.',
                'master_id' => $masterId
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Erreur lors de la fusion des consultants doublons : ' . $e->getMessage(), [
                'exception' => $e,
                'master_id' => $masterId,
                'duplicate_ids' => $duplicateIds
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la fusion : ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission ConsultantController::destroy
     * @permission_desc Supprimer un consultant
     */
    public function destroy($id)
    {
        $consultant = Consultant::findOrFail($id);

        if ($consultant->is_used) {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer ce consultant car il est déjà lié à des prestations.'
            ], 422);
        }

        $consultant->delete();

        return response()->json([
            'success' => true,
            'message' => 'Consultant supprimé avec succès.'
        ]);
    }

    public function get_disponibilite_by_consultant(Request $request, $consultantId)
    {
        $consultant = Consultant::with(['disponibilites' => function ($query) {
            $query->where('is_deleted', false);
        }])->find($consultantId);

        if (!$consultant) {
            return response()->json([
                'message' => 'Consultant introuvable.'
            ], 404);
        }

        if ($consultant->can_consult_out_of_schedule) {
            $disponibilites = collect(DayOfWeek::cases())->map(function ($dayEnum) {
                return [
                    'jour_valeur' => $dayEnum->value,
                    'jour_nom'    => $dayEnum->label(),
                ];
            })->values();
        } else {
            $disponibilites = $consultant->disponibilites->map(function ($dispo) {
                $dayEnum = DayOfWeek::tryFrom((int) $dispo->jour);

                return [
                    'jour_valeur' => $dispo->jour,
                    'jour_nom'    => $dayEnum ? $dayEnum->label() : 'Inconnu',
                ];
            })->unique('jour_valeur')->values();
        }

        return response()->json([
            'has_schedule'   => $disponibilites->isNotEmpty(),
            'consultant'     => [
                'id'                          => $consultant->id,
                'nomcomplet'                  => $consultant->nomcomplet,
                'ref'                         => $consultant->ref,
                'can_consult_out_of_schedule' => $consultant->can_consult_out_of_schedule,
            ],
            'disponibilites' => $disponibilites,
        ], 200);
    }

}
