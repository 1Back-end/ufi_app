<?php

namespace App\Http\Controllers;
use App\Enums\SessionCaisseStatus;
use App\Enums\SessionElementStatus;
use App\Enums\StateFacture;
use App\Enums\StatusRegulation;
use App\Enums\TypePrestation;
use App\Enums\TypeRegulation;
use App\Http\Requests\RegulationRequest;
use App\Models\Acte;
use App\Models\Assureur;
use App\Models\Caisse;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Consultation;
use App\Models\FacturationAssurance;
use App\Models\Facture;
use App\Models\OpsTblHospitalisation;
use App\Models\Prestation;
use App\Models\Regulation;
use App\Models\RegulationMethod;
use App\Models\SessionCaisse;
use App\Models\SessionElement;
use App\Models\Soins;
use App\Models\SpecialRegulation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Rules\ValidateAmountForRegulateFactureRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Symfony\Component\HttpFoundation\Response;


/**
 * @permission_category Gestion des encaissements
 * @permission_module Gestion des prestations
 */
class RegulationController extends Controller
{

    /**
     * @param RegulationRequest $request
     * @return JsonResponse
     *
     * @permission RegulationController::store
     * @permission_desc Effectuer un encaissement
     */
    public function store(RegulationRequest $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');
        $facture = Facture::with('prestation')->find($request->input('facture_id'));

        if (!$facture) {
            return response()->json([
                'message' => "Facture introuvable."
            ], 404);
        }

        $caisse = Caisse::where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->where('is_active', true)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => "Aucune caisse active assignée à cet utilisateur pour ce centre."
            ], 403);
        }

        $session = SessionCaisse::where('user_id', $auth->id)
            ->where('caisse_id', $caisse->id)
            ->where('centre_id', $centreId)
            ->where('etat', SessionCaisseStatus::OUVERTE->value)
            ->latest('ouverture_ts')
            ->first();

        if (!$session) {
            return response()->json([
                'message' => 'Aucune session ouverte trouvée pour cet utilisateur dans ce centre.'
            ], 403);
        }

        if (!Carbon::parse($session->ouverture_ts)->isToday()) {
            return response()->json([
                'message' => 'Impossible d\'encaisser : la session de caisse active appartient à un jour précédent. Veuillez clôturer cette session et en ouvrir une nouvelle pour aujourd\'hui.'
            ], 403);
        }

        $prestationDateRaw = $facture->prestation?->date
            ?? $facture->prestation?->created_at
            ?? $facture->created_at;

        $isPriorPrestation = $prestationDateRaw
            ? !Carbon::parse($prestationDateRaw)->isToday()
            : false;

        $elementStatus = $isPriorPrestation
            ? SessionElementStatus::SOLDE_FACTURE_ANTERIEURE
            : SessionElementStatus::NORMAL;

        foreach ($request->input('regulations') as $reg) {
            $method = RegulationMethod::find($reg['method']);

            if (!$method || !$method->active) {
                return response()->json([
                    'message' => "Le mode de règlement sélectionné est invalide ou inactif."
                ], 422);
            }

            if ($method->comment_required && empty($reg['comment'])) {
                return response()->json([
                    'message' => "Un commentaire est obligatoire pour le mode de règlement : {$method->name}"
                ], 422);
            } elseif ($method->phone_method && empty($reg['phone'])) {
                return response()->json([
                    'message' => "Le numéro de téléphone est obligatoire pour le mode de règlement : {$method->name}"
                ], 422);
            }

            if (!$method->phone_method && !empty($reg['phone'])) {
                return response()->json([
                    'message' => "Le mode de règlement {$method->name} ne nécessite ni n'accepte de numéro de téléphone ni de référence."
                ], 422);
            }
        }

        DB::transaction(function () use (
            $request,
            $facture,
            $centreId,
            $session,
            $auth,
            $isPriorPrestation,
            $elementStatus
        ) {
            $lockedSession = SessionCaisse::lockForUpdate()->findOrFail($session->id);

            foreach ($request->input('regulations') as $reg) {
                $regulation = Regulation::create([
                    'facture_id' => $request->input('facture_id'),
                    'regulation_method_id' => $reg['method'],
                    'centre_id' => $centreId,
                    'amount' => $reg['amount'],
                    'date' => now(),
                    'type' => $request->input('type'),
                    'comment' => $reg['comment'] ?? null,
                    'reason' => $reg['reason'] ?? null,
                    'phone' => $reg['phone'] ?? null,
                    'reference' => $reg['reference'] ?? null,
                    'is_client' => true,
                ]);

                SessionElement::create([
                    'session_id' => $lockedSession->id,
                    'facture_id' => $facture->id,
                    'prestation_id' => $facture->prestation_id,
                    'montant' => $reg['amount'],
                    'status' => $elementStatus->value,
                    'regulation_id' => $regulation->id,
                    'caisse_id' => $lockedSession->caisse_id,
                    'created_by' => $auth->id,
                    'updated_by' => $auth->id,
                    'centre_id' => $centreId,
                    'regulation_method_id' => $reg['method'],
                ]);

                if ($isPriorPrestation) {
                    $lockedSession->increment('amount_account', $reg['amount']);
                } else {
                    $lockedSession->increment('solde', $reg['amount']);
                    $lockedSession->increment('sold_without_small_change', $reg['amount']);
                    $lockedSession->increment('current_sold', $reg['amount']);
                }
            }
        });

        $this->validatedFacture($facture, update: true);

        return response()->json([
            'message' => 'Enregistrement effectué avec succès'
        ], 201);
    }

    /**
     * @param RegulationRequest $request
     * @param Regulation $regulation
     * @return JsonResponse
     *
     * @permission RegulationController::update
     * @permission_desc Mettre à jour une regulation
     */
    public function update(Request $request, Regulation $regulation)
    {
        $centreId = $request->header('centre');

        if ($regulation->state == StatusRegulation::CANCELLED->value) {
            return response()->json([
                'message' => 'La regulation est annulée'
            ], 400);
        }

        $selectedMethod = RegulationMethod::find($request->input('regulation_method_id'));
        $requiresPhone = (bool) ($selectedMethod?->phone_method);

        $request->validate([
            'regulation_method_id' => ['required', 'exists:regulation_methods,id'],
            'amount' => [
                'required',
                'integer',
                new ValidateAmountForRegulateFactureRule(
                    $regulation->facture_id,
                    $request->input('type'),
                    $regulation->id
                ),
            ],
            'reason' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:255'],
            'type' => ['required', new Enum(TypeRegulation::class)],
            'phone' => [Rule::requiredIf($requiresPhone)],
            'reference' => [Rule::requiredIf($requiresPhone)],
        ]);

        $oldAmount = (int) $regulation->amount;
        $newAmount = (int) $request->input('amount');
        $diff = $newAmount - $oldAmount;

        $regulation->loadMissing('facture.prestation');
        $prestationCreatedAt = $regulation->facture?->prestation?->created_at;
        $isPriorPrestation = $prestationCreatedAt
            ? !Carbon::parse($prestationCreatedAt)->isToday()
            : false;

        DB::transaction(function () use (
            $request,
            $regulation,
            $centreId,
            $newAmount,
            $diff,
            $isPriorPrestation
        ) {
            $regulation->update([
                'regulation_method_id' => $request->input('regulation_method_id'),
                'amount' => $newAmount,
                'reason' => $request->input('reason'),
                'comment' => $request->input('comment'),
                'type' => $request->input('type'),
                'phone' => $request->input('phone'),
                'reference' => $request->input('reference'),
                'is_client' => true,
            ]);

            $sessionElement = SessionElement::where('regulation_id', $regulation->id)
                ->where('centre_id', $centreId)
                ->first();

            if ($sessionElement) {
                $currentStatus = $sessionElement->status instanceof SessionElementStatus
                    ? $sessionElement->status
                    : SessionElementStatus::tryFrom((string) $sessionElement->status);

                $isAccountElement = $isPriorPrestation
                    || ($currentStatus?->isAccountOrPrior() ?? false);

                $targetStatus = $isAccountElement
                    ? ($currentStatus?->isAccountOrPrior() ? $currentStatus : SessionElementStatus::SOLDE_FACTURE_ANTERIEURE)
                    : SessionElementStatus::NORMAL;

                $sessionElement->update([
                    'montant' => $newAmount,
                    'regulation_method_id' => $regulation->regulation_method_id,
                    'status' => $targetStatus->value,
                ]);

                if ($diff !== 0 && $sessionElement->session_id) {
                    $session = SessionCaisse::lockForUpdate()->find($sessionElement->session_id);

                    if ($session) {
                        if ($isAccountElement) {
                            if ($diff > 0) {
                                $session->increment('amount_account', $diff);
                            } else {
                                $session->decrement('amount_account', abs($diff));
                            }
                        } else {
                            if ($diff > 0) {
                                $session->increment('solde', $diff);
                                $session->increment('sold_without_small_change', $diff);
                                $session->increment('current_sold', $diff);
                            } else {
                                $session->decrement('solde', abs($diff));
                                $session->decrement('sold_without_small_change', abs($diff));
                                $session->decrement('current_sold', abs($diff));
                            }
                        }
                    }
                }
            }
        });

        $this->validatedFacture($regulation->facture, false, true);

        return response()->json([
            'message' => 'Mise à jour effectuée avec succès'
        ], 202);
    }

    /**
     * @param Regulation $regulation
     * @param Request $request
     * @return JsonResponse
     *
     * @permission RegulationController::cancel
     * @permission_desc Annuler une regulation
     */
    public function cancel(Regulation $regulation, Request $request)
    {
        $centreId = $request->header('centre');

        $request->validate([
            'reason' => 'required|string|max:255',
        ]);

        $regulation->loadMissing('facture.prestation');
        $prestationCreatedAt = $regulation->facture?->prestation?->created_at;
        $isPriorPrestation = $prestationCreatedAt
            ? !Carbon::parse($prestationCreatedAt)->isToday()
            : false;

        $amount = (int) $regulation->amount;
        $facture = $regulation->facture;

        DB::transaction(function () use (
            $request,
            $regulation,
            $centreId,
            $amount,
            $isPriorPrestation
        ) {
            $regulation->update([
                'state' => StatusRegulation::CANCELLED,
                'reason' => $request->input('reason'),
            ]);

            $sessionElement = SessionElement::where('regulation_id', $regulation->id)
                ->where('centre_id', $centreId)
                ->first();

            if ($sessionElement) {
                $currentStatus = $sessionElement->status instanceof SessionElementStatus
                    ? $sessionElement->status
                    : SessionElementStatus::tryFrom((string) $sessionElement->status);

                $isAccountElement = $isPriorPrestation
                    || ($currentStatus?->isAccountOrPrior() ?? false);

                if ($sessionElement->session_id) {
                    $session = SessionCaisse::lockForUpdate()
                        ->where('id', $sessionElement->session_id)
                        ->where('centre_id', $centreId)
                        ->first();

                    if ($session) {
                        if ($isAccountElement) {
                            $session->decrement('amount_account', $amount);
                        } else {
                            $session->decrement('solde', $amount);
                            $session->decrement('current_sold', $amount);
                            $session->decrement('sold_without_small_change', $amount);
                        }
                    }
                }

                $sessionElement->delete();
            }

            $regulation->delete();
        });

        $this->validatedFacture($facture, false, true);

        return response()->json([
            'message' => 'Régulation annulée avec succès'
        ], 202);
    }


    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @throws \Throwable
     * @permission RegulationController::specialRegulation
     * @permission_desc Enregistrer une regulation spéciale
     */
    public function specialRegulation(Request $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Veuillez vous connecter à un centre.'
            ], 422);
        }

        $request->validate([
            'regulation_method_id' => ['required', 'exists:regulation_methods,id'],
            'amount' => ['required', 'numeric'],
            'amount_waiting' => ['required', 'numeric'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'assureur_id' => ['nullable', 'exists:assureurs,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'number_piece' => ['required'],
            'comment' => ['nullable', 'string', 'max:255'],
            'date_piece' => ['required', 'date'],
            'date_reception' => ['required', 'date'],
            'factures' => ['required_if:allFacture,false', 'array'],
            'allFacture' => ['required', 'boolean'],
            'facture_ids' => ['array'],
            'facture_ids.*' => ['exists:factures,id'],
            'factures.*.id' => ['required', 'exists:factures,id'],
            'factures.*.items' => ['array'],
            'factures.*.amount' => ['nullable', 'numeric'],
            'apply_ir' => ['nullable', 'boolean'],
            'total_ir_amount' => ['nullable', 'numeric'],
            'ir_rate' => ['nullable', 'numeric'],
            'apply_tva' => ['nullable', 'boolean'],
            'tva_rate' => ['nullable', 'numeric'],
            'total_tva_amount' => ['nullable', 'numeric'],
            'others_amount_excluded' => ['nullable', 'numeric'],
            'net_to_pay' => ['required', 'numeric'],

            'factures.*.amount_contested' => ['nullable', 'numeric'],
            'factures.*.amount_paid' => ['nullable', 'numeric'],
            'factures.*.amount_ir' => ['nullable', 'numeric'],
            'factures.*.amount_received' => ['nullable', 'numeric'],
            'factures.*.amount_prorate' => ['nullable', 'numeric'],
            'factures.*.others_amount_excluded' => ['nullable', 'numeric'],
        ]);

        $clientId = $request->input('client_id');
        $assureurId = $request->input('assureur_id');

        if (!$clientId && !$assureurId) {
            return response()->json([
                'message' => 'Veuillez fournir soit un client_id, soit un assureur_id.'
            ], 422);
        }

        DB::beginTransaction();
        try {
            $regulationId = $clientId ?? $assureurId;
            $regulationType = $clientId ? Client::class : Assureur::class;

            $specialRegulation = SpecialRegulation::create([
                'client_id' => $clientId,
                'assureur_id' => $assureurId,
                'centre_id' => $centreId,
                'regulation_id' => $regulationId,
                'regulation_type' => $regulationType,
                'regulation_method_id' => $request->input('regulation_method_id'),
                'amount' => $request->input('amount'),
                'amount_waiting' => $request->input('amount_waiting'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'number_piece' => $request->input('number_piece'),
                'date_piece' => $request->input('date_piece'),
                'date_reception' => $request->input('date_reception'),
                'apply_ir' => (bool) $request->input('apply_ir', false),
                'ir_rate' => $request->input('ir_rate', 0),
                'total_ir_amount' => $request->input('total_ir_amount', 0),
                'apply_tva' => (bool) $request->input('apply_tva', false),
                'tva_rate' => $request->input('tva_rate', 0),
                'total_tva_amount' => $request->input('total_tva_amount', 0),
                'others_amount_excluded' => $request->input('others_amount_excluded', 0),
                'net_to_pay' => $request->input('net_to_pay', 0),
                'regulated_at' => now(),
                'status' => 'validated',
            ]);

            if ($assureurId) {
                $start = \Carbon\Carbon::parse($request->input('start_date'))->format('Y-m-d H:i:s');
                $end = \Carbon\Carbon::parse($request->input('end_date'))->format('Y-m-d H:i:s');

                $existing = FacturationAssurance::where('assurance_id', $assureurId)
                    ->where(function ($q) use ($start, $end) {
                        $q->whereBetween('start_date', [$start, $end])
                            ->orWhereBetween('end_date', [$start, $end])
                            ->orWhere(function ($q2) use ($start, $end) {
                                $q2->where('start_date', '<=', $start)
                                    ->where('end_date', '>=', $end);
                            });
                    })
                    ->exists();

                if ($existing) {
                    \Log::info('Facturation déjà existante pour cette période, ignorée.', [
                        'assurance_id' => $assureurId,
                        'start_date' => $start,
                        'end_date' => $end,
                    ]);
                } else {
                    FacturationAssurance::create([
                        'start_date' => $start,
                        'end_date' => $end,
                        'assurance' => Assureur::class,
                        'facture_number' => $request->input('number_piece'),
                        'amount' => $request->input('amount'),
                        'price_after_application_hr' => $request->input('total_ir_amount'),
                        'price_after_application_tva' => $request->input('total_tva_amount') ?? 0,
                        'net_to_pay' => $request->input('net_to_pay'),
                        'created_by' => $auth?->id,
                        'updated_by' => $auth?->id,
                        'assurance_id' => $assureurId,
                    ]);
                }
            }

            if ($request->boolean('allFacture')) {
                $prestations = Prestation::filterInProgress(
                    startDate: $request->input('start_date'),
                    endDate: $request->input('end_date'),
                    assurance: $assureurId,
                    payableBy: $clientId
                )->get();

                $processedFactures = [];
                $excludedIds = $request->input('facture_ids', []);

                foreach ($prestations as $prestation) {
                    $facture = $prestation->factures()
                        ->where('factures.type', 2)
                        ->whereIn('factures.state', [
                            StateFacture::IN_PROGRESS->value,
                            StateFacture::PARTIALLY_PAID->value,
                            StateFacture::ASSURANCE->value,
                            StateFacture::CLIENT->value,
                        ])
                        ->first();

                    if (!$facture || in_array($facture->id, $excludedIds) || isset($processedFactures[$facture->id])) {
                        continue;
                    }

                    $this->processFactureRegulation($facture, $request);
                    $this->updatePrestationPivot($prestation, $facture);

                    $processedFactures[$facture->id] = true;
                }
            }

            foreach ($request->input('factures', []) as $factureData) {
                $facture = Facture::find($factureData['id'] ?? null);

                if (!$facture) {
                    \Log::warning('Facture introuvable ou ID manquant: ' . json_encode($factureData));
                    continue;
                }

                $this->applySpecialRegulationToFacture(
                    facture: $facture,
                    factureData: $factureData,
                    request: $request,
                    centreId: $centreId,
                    clientId: $clientId,
                    assureurId: $assureurId,
                    specialRegulationId: $specialRegulation->id
                );
            }

            DB::commit();

            return response()->json([
                'message' => 'Enregistrement effectué avec succès'
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur SpecialRegulation: ' . $e->getMessage() . ' sur la ligne ' . $e->getLine());
            return response()->json([
                'message' => $e->getMessage()
            ], $e->getCode() === 0 ? Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_BAD_REQUEST);
        }
    }

    protected function applySpecialRegulationToFacture(
        Facture $facture,
        array $factureData,
        Request $request,
                $centreId,
                $clientId,
                $assureurId,
        ?int $specialRegulationId = null
    ): void {
        $amountContested = (float) ($factureData['amount_contested'] ?? 0);
        $amountExcluded = (float) ($factureData['others_amount_excluded'] ?? 0);
        $amountReceived = (float) ($factureData['amount_received'] ?? 0);
        $amountPaidInput = (float) ($factureData['amount_paid'] ?? $amountReceived);

        $isAssurance = !empty($assureurId) || !empty($facture->prestation?->assureur_id);
        $isClientAssoci = !empty($clientId) || !empty($facture->prestation?->payable_by);
        $isClient = !$isAssurance && !$isClientAssoci;

        $regulationAmount = (int) round($amountReceived);

        if ($regulationAmount > 0) {
            $facture->regulations()->create([
                'regulation_method_id' => $request->input('regulation_method_id'),
                'amount' => $regulationAmount,
                'date' => now(),
                'type' => $isAssurance ? 2 : 1,
                'comment' => $request->input('comment'),
                'particular' => true,
                'centre_id' => $centreId,
                'is_for_assurance' => $isAssurance,
                'is_for_client' => $isClient,
                'is_for_client_associ' => $isClientAssoci,
            ]);
        }

        $totalPayeFacture = (float) $facture->regulations()
            ->where('regulations.state', '!=', StatusRegulation::CANCELLED->value)
            ->sum('regulations.amount') / 100;

        $montantAttendu = (float) ($facture->amount ?? 0);

        $isDifferentFromExpected = abs($totalPayeFacture - $montantAttendu) >= 0.01;
        $isFullyPaid = $montantAttendu > 0 && ($totalPayeFacture + 0.01 >= $montantAttendu);

        $regulatedValue = $isFullyPaid ? 2 : StateFacture::PARTIALLY_PAID->value;

        $previousAmountPc = $facture->previous_amount_pc ?? $facture->amount_pc;

        \Log::info('applySpecialRegulationToFacture - calcul règlement', [
            'facture_id' => $facture->id,
            'facture_code' => $facture->code ?? null,
            'is_assurance' => $isAssurance,
            'is_client' => $isClient,
            'is_client_associ' => $isClientAssoci,
            'total_paye_facture' => $totalPayeFacture,
            'montant_attendu' => $montantAttendu,
            'amount_contested' => $amountContested,
            'is_different_from_expected' => $isDifferentFromExpected,
            'is_fully_paid' => $isFullyPaid,
            'contentieux' => $isDifferentFromExpected || $amountContested > 0,
            'regulated_value' => $regulatedValue,
            'previous_amount_pc' => $previousAmountPc,
        ]);

        $facture->update([
            'special_regulation_id' => $specialRegulationId ?? $facture->special_regulation_id,
            'previous_amount_pc' => $previousAmountPc,
            'state' => $isAssurance ? 5 : 6,
            'regulated_at' => now(),
            'is_regulated' => true,
            'regulated' => $regulatedValue,
            'contentieux' => $isDifferentFromExpected || $amountContested > 0,
            'amount_prorate' => $factureData['amount_prorate'] ?? 0,
            'amount_contested' => $amountContested,
            'amount_ir' => $factureData['amount_ir'] ?? 0,
            'amount_received' => $amountReceived,
            'amount_paid' => $amountPaidInput,
            'others_amount_excluded' => $amountExcluded,
        ]);

        if ($facture->prestation) {
            $facture->prestation->update([
                'regulated' => $regulatedValue,
            ]);
        }

        foreach ($factureData['items'] ?? [] as $item) {
            $amount = $item['amount'] ?? 0;

            $relation = match ($facture->prestation?->type) {
                TypePrestation::ACTES => $facture->prestation->actes(),
                TypePrestation::CONSULTATIONS => $facture->prestation->consultations(),
                TypePrestation::SOINS => $facture->prestation->soins(),
                TypePrestation::LABORATOIR => $facture->prestation->examens(),
                TypePrestation::PRODUITS => $facture->prestation->products(),
                TypePrestation::HOSPITALISATION => $facture->prestation->hospitalisations(),
                default => null,
            };

            if ($relation) {
                $relation->updateExistingPivot($item['id'], [
                    'amount_regulate' => $amount,
                ]);
            }
        }
    }


    protected function updatePrestationPivot($prestation, $facture): void
    {
        if (!$prestation || !$facture || !$prestation->type) {
            return;
        }

        switch ($prestation->type) {

            case TypePrestation::ACTES:
                $prestation->actes->each(function ($acte) use ($prestation) {
                    $prestation->actes()
                        ->updateExistingPivot(
                            $acte->id,
                            ['amount_regulate' => $acte->pivot->b * $acte->pivot->k_modulateur * 100]
                        );
                });
                break;

            case TypePrestation::CONSULTATIONS:
                $prestation->consultations->each(function ($consultation) use ($prestation) {
                    $prestation->consultations()
                        ->updateExistingPivot(
                            $consultation->id,
                            ['amount_regulate' => $consultation->pivot->pu * 100]
                        );
                });
                break;

            case TypePrestation::SOINS:
                $prestation->soins->each(function ($soins) use ($prestation) {
                    $prestation->soins()
                        ->updateExistingPivot(
                            $soins->id,
                            ['amount_regulate' => $soins->pivot->pu * 100]
                        );
                });
                break;

            case TypePrestation::LABORATOIR:
                $prestation->examens->each(function ($examen) use ($prestation) {
                    $prestation->examens()
                        ->updateExistingPivot(
                            $examen->id,
                            ['amount_regulate' => $examen->pivot->pu * 100]
                        );
                });
                break;

            case TypePrestation::PRODUITS:
                $prestation->products->each(function ($product) use ($prestation) {
                    $prestation->products()
                        ->updateExistingPivot(
                            $product->id,
                            ['amount_regulate' => $product->pivot->pu * 100]
                        );
                });
                break;

            case TypePrestation::HOSPITALISATION:
                $prestation->hospitalisations->each(function ($hospitalisation) use ($prestation) {
                    $prestation->hospitalisations()
                        ->updateExistingPivot(
                            $hospitalisation->id,
                            ['amount_regulate' => $hospitalisation->pivot->pu * 100]
                        );
                });
                break;

            default:
                \Log::warning("Type de prestation non géré: {$prestation->type}");
                break;
        }
    }

    private function processFactureRegulation(Facture $facture, Request $request): void
    {
        if (!$facture || $facture->state === StateFacture::ASSURANCE) {
            return;
        }

        $this->validatedFacture($facture, true);

        $facture->regulations()->create([
            'regulation_method_id' => $request->input('regulation_method_id'),
            'amount' => $facture->amount_pc,
            'date' => now(),
            'type' => $request->type === 'client' ? 3 : 2,
            'comment' => $request->input('comment'),
            'particular' => true,
        ]);
        $amountPaid = $request->input('amount_paid') ?? $facture->amount_paid ?? 0;

        $facture->update([
            'state' => StateFacture::ASSURANCE->value,
            'regulated_at' => now(),
            'is_regulated' => true,
            'regulated' => 2,
            'contentieux' => $amountPaid != $facture->amount_pc,
        ]);
    }


    public function updateSpecialRegulationItems(Request $request)
    {
        $request->validate([
            'factures' => ['required', 'array'],
            'factures.*.id' => ['required', 'exists:factures,id'],
            'factures.*.items' => ['required', 'array'],
            'factures.*.items.*.id' => ['required'],
            'factures.*.items.*.amount' => ['required', 'numeric'],
            'factures.*.items.*.amount_prorate' => ['nullable', 'numeric'],
            'factures.*.items.*.amount_contested' => ['nullable', 'numeric'],
        ]);

        DB::beginTransaction();
        try {
            foreach ($request->factures as $factureData) {
                $facture = Facture::find($factureData['id']);
                $this->validatedFacture($facture, true);

                foreach ($factureData['items'] as $item) {
                    $prestation = $facture->prestation;
                    $amount = $item['amount'] ?? 0;
                    $amountProrate = $item['amount_prorate'] ?? 0;
                    $isContentieux = ($amountProrate != $amount);
                    $pivotData = [
                        'amount_regulate' => $item['amount'] * 100,
                        'amount_prorate' => $item['amount_prorate'] ?? 0,
                        'amount_contested' => $item['amount_contested'] ?? 0,
                        'contentieux' => $isContentieux,
                    ];

                    switch ($prestation->type) {
                        case TypePrestation::ACTES:
                            $prestation->actes()->updateExistingPivot($item['id'], $pivotData);
                            break;
                        case TypePrestation::CONSULTATIONS:
                            $prestation->consultations()->updateExistingPivot($item['id'], $pivotData);
                            break;
                        case TypePrestation::SOINS:
                            $prestation->soins()->updateExistingPivot($item['id'], $pivotData);
                            break;
                        case TypePrestation::LABORATOIR:
                            $prestation->examens()->updateExistingPivot($item['id'], $pivotData);
                            break;
                        case TypePrestation::PRODUITS:
                            $prestation->products()->updateExistingPivot($item['id'], $pivotData);
                            break;
                        case TypePrestation::HOSPITALISATION:
                            $prestation->hospitalisations()->updateExistingPivot($item['id'], $pivotData);
                            break;
                        default:
                            \Log::warning("Type de prestation non implémenté: {$prestation->type}");
                            break;
                    }
                }
            }

            DB::commit();
            return response()->json([
                'message' => 'Montants des items mis à jour avec succès'
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], $e->getCode() === 0 ? Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Valide l’état d’une facture en fonction des règlements
     *
     * @param Facture $facture
     * @param bool $forcePaid
     * @param bool $update
     * @return void
     */
    protected function validatedFacture(Facture $facture, bool $forcePaid = false, bool $update = false)
    {
        $paidStateValue = 2;

        if ($facture->state?->value === $paidStateValue && !$update) {

            return;
        }

        if ($forcePaid) {
            $facture->update([
                'state' => $paidStateValue,
                'is_regulated' => true,
                'regulated' => 2,
                'regulated_at' => $facture->regulated_at ?? now(),
            ]);

            $facture->prestation()?->update([
                'regulated' => 2,
            ]);

            return;
        }

        $facture->refresh();

        $amount = (float) $facture->regulations()
            ->where('regulations.state', '!=', StatusRegulation::CANCELLED->value)
            ->sum('regulations.amount') / 100;

        $totalRegle = $amount;

        $partAssurance = (float) ($facture->amount_pc ?? 0);
        $partClient = (float) ($facture->amount_client ?? 0);
        $montantFacture = (float) ($facture->amount ?? 0);

        $totalAttendu = max($partAssurance + $partClient, $montantFacture);
        $resteAPayer = max($totalAttendu - $totalRegle, 0);


        if ($totalRegle <= 0) {
            $prestation = $facture->prestation;
            $hasPriseCharge = !empty($facture->prise_charge_id) || !empty($prestation?->prise_charge_id);
            $hasPayableBy = !empty($facture->payable_by) || !empty($prestation?->payable_by);

            if (!$hasPriseCharge && !$hasPayableBy) {
                $facture->prestation()?->update([
                    'regulated' => 5,
                ]);

                return;
            }

            if ($hasPriseCharge) {
                $facture->prestation()?->update([
                    'regulated' => 8,
                ]);
            } elseif ($hasPayableBy) {
                $facture->prestation()?->update([
                    'regulated' => 1,
                ]);

            }

            return;
        }

        if ($totalAttendu > 0 && $totalRegle >= $totalAttendu) {
            $newStateValue = $paidStateValue;
            $regulatedFlag = 2;
        } else {
            $newStateValue = StateFacture::PARTIALLY_PAID->value;
            $regulatedFlag = StateFacture::PARTIALLY_PAID->value;
        }

        $isPaid = $newStateValue === $paidStateValue;

        $facture->update([
            'state' => $newStateValue,
            'is_regulated' => $isPaid,
            'regulated' => $regulatedFlag,
        ]);

        $facture->prestation()?->update([
            'regulated' => $regulatedFlag,
        ]);

    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission RegulationController::ignoreFacture
     * @permission_desc Ingorer les factures qui ne sont pas regler par l’assurance ou un client associer
     */
    public function ignoreFacture(Request $request)
    {
        $request->validate([
            'facture_ids' => ['required', 'array'],
            'facture_ids.*' => ['exists:factures,id']
        ]);

        foreach ($request->facture_ids as $facture_id) {
            $facture = Facture::find($facture_id);
            $this->validatedFacture($facture, true);

            $facture->update([
                'contentieux' => true,
            ]);
        }

        return \response()->json([
            'message' => __('Operation effectuee avec succes ')
        ], 202);
    }





}
