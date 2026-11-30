<?php

namespace App\Http\Controllers;

use App\Enums\StateFacture;
use App\Enums\TypePrestation;
use App\Models\ActivityLogSystem;
use App\Models\ConsultantPaymentPrestation;
use App\Models\Facture;
use App\Models\Prestation;
use App\Models\Regulation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
/**
 * @permission_category Gestion du tableau de bord d'activité
 * @permission_module Gestion des prestations
 * @permission_module Gestion des caisses
 * @permission_module Gestion du laboratoire
 * @permission_module Gestion des stocks
 * @permission_module Paramètres Facturations
 * @permission_module Paramètres Applicatifs
 * @permission_module Gestion des rapports
 */
class DashboardController extends Controller
{
    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_data_for_nursing
     * @permission_desc Statistiques sur les activités lié au sevvice du nursning
     */
    public function get_data_for_nursing(Request $request)
    {
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $centreId = $request->header('centre');

        $prestationsQuery = Prestation::where('type', TypePrestation::CONSULTATIONS)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalPrestations = $prestationsQuery->count();
        $prestationIds = $prestationsQuery->pluck('id');

        $dossiersQuery = \App\Models\DossierConsultation::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalDossiers = $dossiersQuery->count();
        $dossiersList = $dossiersQuery->get(['id', 'created_at', 'created_by']);

        $surplusCount = max(0, $totalDossiers - $totalPrestations);
        $deficitCount = max(0, $totalPrestations - $totalDossiers);

        if ($totalPrestations === 0 && $totalDossiers === 0) {
            $message = "Aucune activité (prestation ni dossier) enregistrée pour cette période.";
        } elseif ($totalDossiers === 0 && $totalPrestations > 0) {
            $message = "Attention : Aucun dossier de consultation n'a été ouvert pour les {$totalPrestations} prestations enregistrées.";
        } elseif ($totalDossiers === $totalPrestations) {
            $message = "Parfait : le nombre de dossiers de consultation est en adéquation totale avec les prestations.";
        } elseif ($surplusCount > 0) {
            $message = "Attention : On observe un surplus de {$surplusCount} dossier(s) par rapport au nombre de prestations.";
        } else {
            $message = "Alerte : Il manque {$deficitCount} dossier(s) de consultation par rapport aux prestations enregistrées.";
        }

        $distributionByiciaire = \App\Models\DossierConsultation::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            })
            ->select('created_by', \DB::raw('count(*) as total'))
            ->with('creator:id,nom_utilisateur')
            ->groupBy('created_by')
            ->get()
            ->map(function ($item) {
                return [
                    'user_id' => $item->created_by,
                    'user_name' => $item->creator->nom_utilisateur ?? 'Inconnu',
                    'total_dossiers' => $item->total,
                ];
            });

        return response()->json([
            'success' => true,
            'message' => $message,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'centre_id' => $centreId,
            ],
            'data' => [
                'total_prestations_consultations' => $totalPrestations,
                'prestation_ids' => $prestationIds,
                'total_dossiers_consultation' => $totalDossiers,
                'dossiers_list' => $dossiersList,
                'surplus_dossiers' => $surplusCount,
                'deficit_dossiers' => $deficitCount,
                'distribution_dossiers_by_user' => $distributionByiciaire,
            ]
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_data_for_imagerie
     * @permission_desc Statistiques sur les activités lié au service d'imagerie
     */
    public function get_data_for_imagerie(Request $request)
    {
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        // Récupération du centre depuis les en-têtes de la requête
        $centreId = $request->header('centre');

        // 1. Requête des prestations d'imagerie/actes filtrée par date et par centre
        $prestationsQuery = Prestation::where('type', TypePrestation::ACTES)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalPrestations = $prestationsQuery->count();
        $prestationIds = $prestationsQuery->pluck('id');

        // 2. Requête des bilans d'actes filtrée par date et par centre
        $bilansQuery = \App\Models\BilanActeRendezVous::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalBilans = $bilansQuery->count();
        $bilansList = $bilansQuery->get(['id', 'created_at', 'created_by', 'titre']);

        // Calcul du surplus et du déficit
        $surplusCount = max(0, $totalBilans - $totalPrestations);
        $deficitCount = max(0, $totalPrestations - $totalBilans);

        if ($totalPrestations === 0 && $totalBilans === 0) {
            $message = "Aucune prestation ni aucun bilan d'imagerie enregistrés sur cette période.";
        } elseif ($totalBilans === 0 && $totalPrestations > 0) {
            $message = "Attention : Aucun bilan d'imagerie n'a été établi pour ces {$totalPrestations} prestation(s) enregistrée(s).";
        } elseif ($totalBilans === $totalPrestations) {
            $message = "Parfait : le nombre de bilans d'imagerie est en adéquation totale avec les prestations.";
        } elseif ($surplusCount > 0) {
            $message = "Attention : On observe un surplus de {$surplusCount} bilan(s) d'imagerie par rapport aux prestations enregistrées.";
        } else {
            $message = "Alerte : Il manque {$deficitCount} bilan(s) d'imagerie par rapport aux prestations enregistrées.";
        }

        $distributionByiciaire = \App\Models\BilanActeRendezVous::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            })
            ->select('created_by', \DB::raw('count(*) as total'))
            ->with('creator:id,nom_utilisateur')
            ->groupBy('created_by')
            ->get()
            ->map(function ($item) {
                return [
                    'user_id' => $item->created_by,
                    'user_name' => $item->creator->nom_utilisateur ?? 'Inconnu',
                    'total_dossiers' => $item->total,
                ];
            });

        return response()->json([
            'success' => true,
            'message' => $message,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'centre_id' => $centreId,
            ],
            'data' => [
                'total_prestations_imagerie' => $totalPrestations,
                'prestation_ids' => $prestationIds,
                'total_bilans_imagerie' => $totalBilans,
                'bilans_list' => $bilansList,
                'surplus_bilans' => $surplusCount,
                'deficit_bilans' => $deficitCount,
                'distribution_dossiers_by_user' => $distributionByiciaire,
            ]
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_prestations_and_factures
     * @permission_desc Statistiques sur les prestations et les factures
     */
    public function get_prestations_and_factures(Request $request)
    {
        $startDate = $request->input('start_date') ? Carbon::parse($request->input('start_date'))->startOfDay() : Carbon::yesterday()->startOfDay();
        $endDate = $request->input('end_date') ? Carbon::parse($request->input('end_date'))->endOfDay() : Carbon::yesterday()->endOfDay();

        $centreId = $request->header('centre');

        $prestationsQuery = Prestation::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalPrestations = $prestationsQuery->count();
        $distributionPrestations = $prestationsQuery->select('created_by', DB::raw('count(*) as total'))
            ->with('createdBy:id,nom_utilisateur')
            ->groupBy('created_by')
            ->get()
            ->map(fn($item) => [
                'user_id' => $item->created_by,
                'user_name' => $item->createdBy->nom_utilisateur ?? 'Inconnu',
                'total' => $item->total,
            ]);

        $facturesQuery = Facture::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalFactures = $facturesQuery->count();
        $montantTotalFactures = $facturesQuery->sum('amount') / 100;

        $distributionFactures = $facturesQuery->select('created_by', DB::raw('count(*) as total_count'), DB::raw('sum(amount) as total_amount'))
            ->with('createdBy:id,nom_utilisateur')
            ->groupBy('created_by')
            ->get()
            ->map(fn($item) => [
                'user_id' => $item->created_by,
                'user_name' => $item->createdBy->nom_utilisateur ?? 'Inconnu',
                'total_count' => $item->total_count,
                'total_amount' => $item->total_amount / 100,
            ]);

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'centre_id' => $centreId,
            ],
            'data' => [
                'prestations' => ['total' => $totalPrestations, 'distribution_by_user' => $distributionPrestations],
                'factures' => ['total_count' => $totalFactures, 'total_amount' => $montantTotalFactures, 'distribution_by_user' => $distributionFactures],
            ]
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_factures_and_encaissements
     * @permission_desc Statistiques sur les factures et les encaissements
     */
    public function get_factures_and_encaissements(Request $request)
    {
        $startDate = $request->input('start_date') ? Carbon::parse($request->input('start_date'))->startOfDay() : Carbon::yesterday()->startOfDay();
        $endDate = $request->input('end_date') ? Carbon::parse($request->input('end_date'))->endOfDay() : Carbon::yesterday()->endOfDay();

        $centreId = $request->header('centre');

        $facturesQuery = Facture::whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $totalFactures = $facturesQuery->count();
        $montantTotalFactures = $facturesQuery->sum('amount') / 100;

        $distributionFactures = $facturesQuery->select('created_by', DB::raw('count(*) as total_count'), DB::raw('sum(amount) as total_amount'))
            ->with('createdBy:id,nom_utilisateur')
            ->groupBy('created_by')
            ->get()
            ->map(fn($item) => [
                'user_id' => $item->created_by,
                'user_name' => $item->createdBy->nom_utilisateur ?? 'Inconnu',
                'total_count' => $item->total_count,
                'total_amount' => $item->total_amount / 100,
            ]);

        $regulationsQuery = Regulation::whereBetween('created_at', [$startDate, $endDate]);

        $totalEncaissementsCount = $regulationsQuery->count();
        $montantTotalEncaissements = $regulationsQuery->sum('amount') / 100;

        $distributionEncaissements = $regulationsQuery->select('created_by', DB::raw('count(*) as total_count'), DB::raw('sum(amount) as total_amount'))
            ->with('createdBy:id,nom_utilisateur')
            ->groupBy('created_by')
            ->get()
            ->map(fn($item) => [
                'user_id' => $item->created_by,
                'user_name' => $item->createdBy->nom_utilisateur ?? 'Inconnu',
                'total_count' => $item->total_count,
                'total_amount' => $item->total_amount / 100,
            ]);

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'centre_id' => $centreId,
            ],
            'data' => [
                'factures' => ['total_count' => $totalFactures, 'total_amount' => $montantTotalFactures, 'distribution_by_user' => $distributionFactures],
                'encaissements' => ['total_count' => $totalEncaissementsCount, 'total_amount' => $montantTotalEncaissements, 'distribution_by_user' => $distributionEncaissements],
            ]
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getConnectedUsersByDate
     * @permission_desc Statistiques sur les utilisateurs connectés et le suivi de leur présence
     */
    public function getConnectedUsersByDate(Request $request)
    {
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::today()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::today()->endOfDay();

        $users = User::where('connected', true)
            ->whereBetween('updated_at', [$startDate, $endDate])
            ->get([
                'id',
                'nom_utilisateur',
                'prenom',
                'email',
                'first_connection',
                'last_connected',
                'updated_at'
            ]);

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'total' => $users->count(),
            'users' => $users
        ], Response::HTTP_OK);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getConsultantPaymentsByDate
     * @permission_desc Suivi et statistiques des paiements effectués aux consultants par période et par caisse
     */
    public function getConsultantPaymentsByDate(Request $request)
    {
        $centreId = $request->header('centre');
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $payments = ConsultantPaymentPrestation::with([
            'consultant:id,nom,prenom',
            'caisse:id,code,name',
            'creator:id,nom_utilisateur,prenom'
        ])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            })
            ->get();

        $formattedPayments = $payments->values()->map(function ($payment, $index) {
            return [
                'index' => $index + 1,
                'id' => $payment->id,
                'consultant' => $payment->consultant ? [
                    'id' => $payment->consultant->id,
                    'nom_complet' => trim($payment->consultant->prenom . ' ' . $payment->consultant->nom),
                ] : null,
                'amount' => $payment->amount,
                'caisse' => $payment->caisse ? [
                    'id' => $payment->caisse->id,
                    'code' => $payment->caisse->code,
                    'name' => $payment->caisse->name,
                ] : null,
                'effectue_par' => $payment->creator ? [
                    'id' => $payment->creator->id,
                    'nom_utilisateur' => $payment->creator->nom_utilisateur,
                    'prenom' => $payment->creator->prenom,
                ] : null,
                'created_at' => $payment->created_at,
            ];
        });

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'total' => $formattedPayments->count(),
            'payments' => $formattedPayments
        ], Response::HTTP_OK);

    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_facture_for_assurance
     * @permission_desc Suivi et statistiques des factures par assurance par période
     */
    public function get_facture_for_assurance(Request $request)
    {
        $centreId = $request->header('centre');

        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $prestations = Prestation::where('centre_id', $centreId)
            ->whereNotNull('prise_charge_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->with('priseCharge.assureur')
            ->get();

        $result = $prestations->groupBy(function ($prestation) {
            return $prestation->priseCharge?->assureur?->id ?? 'inconnu';
        })->map(function ($prestationsGroup, $assureurId) use ($startDate, $endDate, $centreId) {

            $firstPrestation = $prestationsGroup->first();
            $assureur = $firstPrestation->priseCharge?->assureur;

            $priseChargeIds = $prestationsGroup->pluck('prise_charge_id')->unique();

            $factures = \App\Models\Facture::whereHas('prestation', function ($q) use ($priseChargeIds, $centreId, $startDate, $endDate) {
                $q->whereIn('prise_charge_id', $priseChargeIds)
                    ->where('centre_id', $centreId)
                    ->whereBetween('created_at', [$startDate, $endDate]);
            })->get();

            return [
                'assureur_id' => $assureurId,
                'assureur_nom' => $assureur?->nom ?? $assureur?->nom_abrege ?? 'Inconnu',
                'nombre_factures' => $factures->count(),
                'montant_total' => $factures->sum('amount_pc')
            ];
        })->values();

        return response()->json([
            'data' => $result,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ], 200);
    }


    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_paid_consultant_payments
     * @permission_desc Suivi et statistiques des consultants payé et non payé
     */
    public function get_paid_consultant_payments(Request $request)
    {
        $centreId = $request->header('centre');

        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $query = Prestation::where('centre_id', $centreId)
            ->where('consultant_amount', '>', 0)
            ->whereBetween('created_at', [$startDate, $endDate]);

        $totalCount = (clone $query)->count();

        $paidQuery = (clone $query)->where('consultant_amount_status', 'paid');
        $countPaid = $paidQuery->count();
        $amountPaid = $paidQuery->sum('consultant_amount');

        $pendingQuery = (clone $query)->where('consultant_amount_status', 'available');
        $countPending = $pendingQuery->count();
        $amountPending = $pendingQuery->sum('consultant_amount');

        $prestations = $query->with('consultant:id,nomcomplet')->get();

        return response()->json([
            'message' => 'Statistiques des paiements consultants récupérées avec succès.',
            'periode' => [
                'start_date' => $startDate->toDateTimeString(),
                'end_date'   => $endDate->toDateTimeString(),
            ],
            'stats' => [
                'total_prestations' => $totalCount,
                'paid' => [
                    'count' => $countPaid,
                    'total_amount' => (double) $amountPaid,
                ],
                'pending' => [
                    'count' => $countPending,
                    'total_amount' => (double) $amountPending,
                ],
            ],
            'data' => $prestations
        ], 200);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_facture_for_partner
     * @permission_desc Suivi et statistiques des factures par partenaire payeur par période
     */
    public function get_facture_for_partner(Request $request)
    {
        $centreId = $request->header('centre');

        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $result = Prestation::where('centre_id', $centreId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('payable_by')
            ->with('payableBy')
            ->get()
            ->groupBy('payable_by')
            ->map(function ($prestationsGroup, $payableById) use ($centreId, $startDate, $endDate) {

                $firstPrestation = $prestationsGroup->first();
                $partenaire = $firstPrestation?->payableBy;

                $prestationIds = $prestationsGroup->pluck('id');

                $factures = \App\Models\Facture::whereHas('prestation', function ($q) use ($prestationIds, $centreId, $startDate, $endDate) {
                    $q->whereIn('id', $prestationIds)
                        ->where('centre_id', $centreId)
                        ->whereBetween('created_at', [$startDate, $endDate]);
                })->distinct()->get();

                return [
                    'partenaire_id' => $partenaire?->id ?? $payableById,
                    'partenaire_nom' => $partenaire?->nomcomplet_client ?? $partenaire?->nom_cli ?? '',
                    'nombre_factures' => $factures->count(),
                    'montant_total' => $factures->sum('amount')
                ];
            })->values();

        return response()->json([
            'data' => $result,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ], 200);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getInsuranceRecoveriesKpi
     * @permission_desc Suivi et statistiques sur le recouvrements des factures assurances
     */
    public function getInsuranceRecoveriesKpi(Request $request)
    {
        $centreId = $request->header('centre');

        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $facturesQuery = Facture::where('centre_id', $centreId)
            ->whereBetween('regulated_at', [$startDate, $endDate]);

        $totalFacturesCount = $facturesQuery->count();

        $totalFacturesAmount = $facturesQuery->sum('amount_pc') / 100;
        $totalRecouvrementAmount = $facturesQuery->sum('amount_paid');

        $totalContentieuxAmount = $totalFacturesAmount - $totalRecouvrementAmount;

        $tauxRecouvrement = $totalFacturesAmount > 0
            ? round(($totalRecouvrementAmount / $totalFacturesAmount) * 100, 2)
            : 0;

        $chartData = Facture::where('centre_id', $centreId)
            ->whereBetween('regulated_at', [$startDate, $endDate])
            ->selectRaw('DATE(regulated_at) as date, COUNT(*) as count, SUM(amount_pc) as total_amount, SUM(amount_paid) as total_paid')
            ->groupByRaw('DATE(regulated_at)')
            ->orderBy('date')
            ->get()
            ->map(function ($item) {
                $item->total_amount = (double) ($item->total_amount / 100);
                $item->total_paid = (double) ($item->total_paid);
                return $item;
            });

        return response()->json([
            'message' => 'KPI des factures et recouvrements récupéré avec succès.',
            'periode' => [
                'start_date' => $startDate->toDateTimeString(),
                'end_date'   => $endDate->toDateTimeString(),
            ],
            'kpi' => [
                'total_factures_count' => $totalFacturesCount,
                'total_factures_amount' => (double) $totalFacturesAmount,
                'total_recouvrement_amount' => (double) $totalRecouvrementAmount,
                'total_contentieux_amount' => (double) $totalContentieuxAmount,
                'taux_recouvrement' => $tauxRecouvrement,
            ],
            'chart_data' => $chartData,
        ], 200);
    }

    public function get_statics_by_users_in_labo(Request $request)
    {
        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $centreId = $request->header('centre');

        $query = Prestation::where('centre_id', $centreId)
            ->whereBetween('created_at', [$startDate, $endDate]);
    }


    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::systemActivityKpi
     * @permission_desc Suivi des activitées du système
     */
    public function systemActivityKpi(Request $request): JsonResponse
    {
        $centreId = $request->header('centre');

        try {
            $start = $request->filled('start_date')
                ? Carbon::parse($request->input('start_date'))->startOfDay()
                : now()->startOfDay();

            $end = $request->filled('end_date')
                ? Carbon::parse($request->input('end_date'))->endOfDay()
                : now()->endOfDay();
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Format de date invalide.',
            ], 422);
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        $query = ActivityLogSystem::query()
            ->when($centreId, fn ($q) => $q->where('centre_id', $centreId))
            ->whereBetween('created_at', [$start, $end]);

        return response()->json([
            'total_activities' => (clone $query)->count(),
            'by_event' => (clone $query)
                ->selectRaw('event, COUNT(*) as total')
                ->whereNotNull('event')
                ->groupBy('event')
                ->pluck('total', 'event'),
            'by_module' => (clone $query)
                ->selectRaw('module, COUNT(*) as total')
                ->whereNotNull('module')
                ->groupBy('module')
                ->orderByRaw('COUNT(*) DESC')
                ->get(),
            'recent' => (clone $query)
                ->with('user:id,nom_utilisateur,login')
                ->select([
                    'id',
                    'event',
                    'category',
                    'module',
                    'subject_id',
                    'route_or_action',
                    'meta',
                    'user_id',
                    'created_at',
                ])
                ->latest('created_at')
                ->get(),
        ]);
    }
}
