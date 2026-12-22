<?php

namespace App\Http\Controllers;

use App\Enums\StateFacture;
use App\Enums\TransfertFondsTamponStatus;
use App\Enums\TypePrestation;
use App\Models\ActivityLogSystem;
use App\Models\Client;
use App\Models\ConsultantPaymentPrestation;
use App\Models\Facture;
use App\Models\Prestation;
use App\Models\PrestationCancellationCount;
use App\Models\Regulation;
use App\Models\RendezVous;
use App\Models\SessionCaisse;
use App\Models\TransfertFonds;
use App\Models\TransfertFondsTampon;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::get_prestations_canceled
     * @permission_desc Suivi et statistiques sur les prestations annulées
     */
    public function get_prestations_canceled(Request $request)
    {
        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::today()->startOfDay();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::today()->endOfDay();

        $centreId = $request->header('centre') ?? $request->input('centre_id');

        $query = PrestationCancellationCount::with([
            'user:id,nom_utilisateur,email',
            'centre:id,name',
            'creator:id,nom_utilisateur',
            'updater:id,nom_utilisateur',
        ])
            ->when($centreId, function ($q) use ($centreId) {
                $q->where('centre_id', $centreId);
            })
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('last_cancelled_at', [$startDate, $endDate])
                    ->orWhere(function ($sub) use ($startDate, $endDate) {
                        $sub->whereNull('last_cancelled_at')
                            ->whereBetween('updated_at', [$startDate, $endDate]);
                    });
            })
            ->orderByDesc('last_cancelled_at');

        $items = $query->get();

        return response()->json([
            'period' => [
                'start_date' => $startDate->toDateTimeString(),
                'end_date'   => $endDate->toDateTimeString(),
            ],
            'total_cancellations' => (int) $items->sum('cancel_count'),
            'data'                => $items,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getClientsStats
     * @permission_desc Suivi et évolution des patients
     */
    public function getClientsStats(Request $request)
    {

        $now = Carbon::now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $baseQuery = Client::query();

        $totalClients = (clone $baseQuery)->count();

        $currentMonthCount = (clone $baseQuery)
            ->whereBetween('created_at', [$currentMonthStart, $now])
            ->count();

        $previousMonthCount = (clone $baseQuery)
            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])
            ->count();

        if ($previousMonthCount > 0) {
            $growthPercent = round((($currentMonthCount - $previousMonthCount) / $previousMonthCount) * 100, 1);
        } else {
            $growthPercent = $currentMonthCount > 0 ? 100 : 0;
        }

        return response()->json([
            'success'        => true,
            'total'          => $totalClients,
            'current_month'  => $currentMonthCount,
            'previous_month' => $previousMonthCount,
            'growth_percent' => $growthPercent,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getPrestationsStats
     * @permission_desc Suivi et évolution des prestations
     */
    public function getPrestationsStats(Request $request)
    {
        $centreId = $request->header('centre') ?? $request->input('centre_id');

        $now = Carbon::now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $baseQuery = Prestation::query()
            ->whereNull('cancelled_at')
            ->where(function ($q) {
                $q->whereNull('regulated')
                    ->orWhere('regulated', '!=', 3);
            })
            ->when($centreId && Schema::hasColumn('prestations', 'centre_id'), function ($q) use ($centreId) {
                $q->where('centre_id', $centreId);
            });

        $totalPrestations = (clone $baseQuery)->count();

        $currentMonthCount = (clone $baseQuery)
            ->whereBetween('created_at', [$currentMonthStart, $now])
            ->count();

        $previousMonthCount = (clone $baseQuery)
            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])
            ->count();

        if ($previousMonthCount > 0) {
            $growthPercent = round((($currentMonthCount - $previousMonthCount) / $previousMonthCount) * 100, 1);
        } else {
            $growthPercent = $currentMonthCount > 0 ? 100 : 0;
        }

        return response()->json([
            'success'        => true,
            'total'          => $totalPrestations,
            'current_month'  => $currentMonthCount,
            'previous_month' => $previousMonthCount,
            'growth_percent' => $growthPercent,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getRendezVousStats
     * @permission_desc Suivi et évolution des rendez vous
     */
    public function getRendezVousStats(Request $request)
    {
        $centreId = $request->header('centre') ?? $request->input('centre_id');

        $now = Carbon::now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $baseQuery = RendezVous::query()
            ->when($centreId && Schema::hasColumn('appointments', 'centre_id'), function ($q) use ($centreId) {
                $q->where('centre_id', $centreId);
            });

        $totalRendezVous = (clone $baseQuery)->count();

        $currentMonthCount = (clone $baseQuery)
            ->where(function ($q) use ($currentMonthStart, $now) {
                $q->whereBetween('appointment_date', [$currentMonthStart->toDateString(), $now->toDateString()])
                    ->orWhere(function ($sub) use ($currentMonthStart, $now) {
                        $sub->whereNull('appointment_date')
                            ->whereBetween('created_at', [$currentMonthStart, $now]);
                    });
            })
            ->count();

        $previousMonthCount = (clone $baseQuery)
            ->where(function ($q) use ($previousMonthStart, $previousMonthEnd) {
                $q->whereBetween('appointment_date', [$previousMonthStart->toDateString(), $previousMonthEnd->toDateString()])
                    ->orWhere(function ($sub) use ($previousMonthStart, $previousMonthEnd) {
                        $sub->whereNull('appointment_date')
                            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd]);
                    });
            })
            ->count();

        if ($previousMonthCount > 0) {
            $growthPercent = round((($currentMonthCount - $previousMonthCount) / $previousMonthCount) * 100, 1);
        } else {
            $growthPercent = $currentMonthCount > 0 ? 100 : 0;
        }

        return response()->json([
            'success'        => true,
            'total'          => $totalRendezVous,
            'current_month'  => $currentMonthCount,
            'previous_month' => $previousMonthCount,
            'growth_percent' => $growthPercent,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getTransfertsValidesStats
     * @permission_desc Suivi et évolution des transferts de caisses validés
     */
    public function getTransfertsValidesStats(Request $request)
    {
        $now = Carbon::now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $baseQuery = TransfertFonds::query()
            ->whereNotNull('validated_by')
            ->whereNull('rejected_at');

        $currentCount = (clone $baseQuery)
            ->whereBetween('created_at', [$currentMonthStart, $now])
            ->count();

        $previousCount = (clone $baseQuery)
            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])
            ->count();

        if ($previousCount > 0) {
            $growthPercent = round((($currentCount - $previousCount) / $previousCount) * 100, 1);
        } else {
            $growthPercent = $currentCount > 0 ? 100.0 : 0.0;
        }

        return response()->json([
            'success'        => true,
            'current_count'  => $currentCount,
            'previous_count' => $previousCount,
            'growth_percent' => $growthPercent,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getTransfertsValidesStats
     * @permission_desc Suivi et évolution des transferts de caisses tampons
     */
    public function getTransfertsTamponRepartitionStats(Request $request)
    {
        $rows = TransfertFondsTampon::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalGlobal = (int) $rows->sum();

        $items = collect(TransfertFondsTamponStatus::cases())->map(function (TransfertFondsTamponStatus $status) use ($rows, $totalGlobal) {
            $count = (int) ($rows[$status->value] ?? 0);
            $percentage = $totalGlobal > 0 ? round(($count / $totalGlobal) * 100, 1) : 0.0;

            return [
                'status'     => $status->value,
                'label'      => $status->label(),
                'color'      => $status->color(),
                'count'      => $count,
                'percentage' => $percentage,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'total'   => $totalGlobal,
            'items'   => $items,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getPrestationsCancellationStats
     * @permission_desc Suivi et évolution des prestations annulées
     */
    public function getPrestationsAnnuleesStats(Request $request)
    {
        $now = Carbon::now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $baseQuery = Prestation::query()
            ->where('regulated', 3);

        $currentCount = (clone $baseQuery)
            ->whereBetween('created_at', [$currentMonthStart, $now])
            ->count();

        $previousCount = (clone $baseQuery)
            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])
            ->count();

        if ($previousCount > 0) {
            $growthPercent = round((($currentCount - $previousCount) / $previousCount) * 100, 1);
        } else {
            $growthPercent = $currentCount > 0 ? 100.0 : 0.0;
        }

        return response()->json([
            'success'        => true,
            'current_count'  => $currentCount,
            'previous_count' => $previousCount,
            'growth_percent' => $growthPercent,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getSoldeJournalierStats
     * @permission_desc Suivi et évolution du solde journalier de caisse
     */
    public function getSoldeJournalierStats(Request $request)
    {
        $now = Carbon::now();
        $todayStart = $now->copy()->startOfDay();
        $yesterdayStart = $now->copy()->subDay()->startOfDay();
        $yesterdayEnd = $now->copy()->subDay()->endOfDay();

        $openQuery = SessionCaisse::query()
            ->whereNull('fermeture_ts');

        $currentBalance = (float) (clone $openQuery)
            ->whereBetween('ouverture_ts', [$todayStart, $now])
            ->selectRaw('COALESCE(SUM(COALESCE(solde, 0) + COALESCE(amount_account, 0)), 0) as total')
            ->value('total');

        $previousBalance = (float) (clone $openQuery)
            ->whereBetween('ouverture_ts', [$yesterdayStart, $yesterdayEnd])
            ->selectRaw('COALESCE(SUM(COALESCE(solde, 0) + COALESCE(amount_account, 0)), 0) as total')
            ->value('total');

        $openSessionsCount = (clone $openQuery)
            ->whereBetween('ouverture_ts', [$todayStart, $now])
            ->count();

        if ($previousBalance != 0.0) {
            $growthPercent = round((($currentBalance - $previousBalance) / abs($previousBalance)) * 100, 1);
        } else {
            $growthPercent = $currentBalance > 0 ? 100.0 : ($currentBalance < 0 ? -100.0 : 0.0);
        }

        return response()->json([
            'success'             => true,
            'current_balance'     => round($currentBalance, 2),
            'previous_balance'    => round($previousBalance, 2),
            'open_sessions_count' => $openSessionsCount,
            'growth_percent'      => $growthPercent,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getEncaissementsCurveStats
     * @permission_desc Suivi et évolution des encaissements
     */
    public function getEncaissementsCurveStats(Request $request)
    {
        $granularity = $request->get('granularity', 'day');
        $now = Carbon::now();

        if ($granularity === 'month') {
            $start = $now->copy()->subMonthsNoOverflow(11)->startOfMonth();
            $end = $now->copy()->endOfMonth();
            $format = '%Y-%m';
            $period = CarbonPeriod::create($start, '1 month', $end);
        } else {
            $days = max(7, min(90, (int) $request->get('days', 30)));
            $start = $now->copy()->subDays($days - 1)->startOfDay();
            $end = $now->copy()->endOfDay();
            $format = '%Y-%m-%d';
            $period = CarbonPeriod::create($start, '1 day', $end);
        }

        $query = Regulation::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()]);

        if ($request->filled('centre_id')) {
            $query->where('centre_id', $request->integer('centre_id'));
        }

        $rows = $query
            ->selectRaw("DATE_FORMAT(date, '{$format}') as bucket, COALESCE(SUM(amount), 0) / 100 as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $labels = [];
        $values = [];
        $variations = [];
        $prev = null;

        foreach ($period as $dt) {
            $key = $dt->format($granularity === 'month' ? 'Y-m' : 'Y-m-d');
            $amount = round((float) ($rows[$key] ?? 0), 2);

            if ($prev === null) {
                $variation = 0.0;
            } elseif ($prev != 0.0) {
                $variation = round((($amount - $prev) / abs($prev)) * 100, 1);
            } else {
                $variation = $amount > 0 ? 100.0 : 0.0;
            }

            $labels[] = $dt->format($granularity === 'month' ? 'm/Y' : 'd/m');
            $values[] = $amount;
            $variations[] = $variation;
            $prev = $amount;
        }

        $totalPeriod = round(array_sum($values), 2);

        $nonZeroValues = array_values(array_filter($values, fn ($v) => $v > 0));
        $nonZeroCount = count($nonZeroValues);
        $lastValue = $nonZeroCount >= 1 ? $nonZeroValues[$nonZeroCount - 1] : 0.0;
        $prevValue = $nonZeroCount >= 2 ? $nonZeroValues[$nonZeroCount - 2] : 0.0;

        $lastPoint = $values[count($values) - 1] ?? 0.0;

        if (count($values) >= 2 && $lastPoint == 0.0) {
            $globalGrowth = 0.0;
        } elseif ($prevValue != 0.0) {
            $globalGrowth = round((($lastValue - $prevValue) / abs($prevValue)) * 100, 1);
        } else {
            $globalGrowth = $lastValue > 0 ? 100.0 : 0.0;
        }

        return response()->json([
            'success'        => true,
            'granularity'    => $granularity,
            'labels'         => $labels,
            'values'         => $values,
            'variations'     => $variations,
            'total_period'   => $totalPeriod,
            'growth_percent' => $globalGrowth,
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission DashboardController::getEncaissementsByMethodStats
     * @permission_desc Suivi et évolution des encaissements par modes de reglèments
     */
    public function getEncaissementsByMethodStats(Request $request)
    {
        $query = Regulation::query()
            ->join('regulation_methods', 'regulations.regulation_method_id', '=', 'regulation_methods.id')
            ->whereNull('regulations.deleted_at');

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('regulations.date', [
                Carbon::parse($request->get('start_date'))->toDateString(),
                Carbon::parse($request->get('end_date'))->toDateString(),
            ]);
        } elseif ($request->filled('days')) {
            $days = max(1, min(365, (int) $request->get('days')));
            $query->where('regulations.date', '>=', Carbon::now()->subDays($days - 1)->toDateString());
        }

        $rows = $query
            ->selectRaw('regulation_methods.id as method_id')
            ->selectRaw('regulation_methods.name as method_name')
            ->selectRaw('regulation_methods.type_regulation as type_regulation')
            ->selectRaw('COALESCE(SUM(regulations.amount), 0) / 100 as total_amount')
            ->selectRaw('COUNT(regulations.id) as tx_count')
            ->groupBy('regulation_methods.id', 'regulation_methods.name', 'regulation_methods.type_regulation')
            ->orderByDesc('total_amount')
            ->get();

        $grandTotal = round((float) $rows->sum('total_amount'), 2);

        $items = $rows->map(function ($row) use ($grandTotal) {
            $amount = round((float) $row->total_amount, 2);
            $sharePercent = $grandTotal > 0 ? round(($amount / $grandTotal) * 100, 1) : 0.0;

            return [
                'id'              => $row->method_id,
                'label'           => $row->method_name,
                'type_regulation' => $row->type_regulation,
                'amount'          => $amount,
                'count'           => (int) $row->tx_count,
                'share_percent'   => $sharePercent,
            ];
        })->values();

        return response()->json([
            'success'     => true,
            'total'       => $grandTotal,
            'labels'      => $items->pluck('label'),
            'values'      => $items->pluck('amount'),
            'percentages' => $items->pluck('share_percent'),
            'items'       => $items,
        ]);
    }
}
