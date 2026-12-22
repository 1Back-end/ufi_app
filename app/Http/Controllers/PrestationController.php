<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentDuration;
use App\Enums\CommissionCalculationType;
use App\Enums\CommissionContext;
use App\Enums\CommissionStatus;
use App\Enums\RendezVousType;
use App\Enums\SessionCaisseStatus;
use App\Enums\SessionElementStatus;
use App\Enums\StateExamen;
use App\Enums\StateFacture;
use App\Enums\StatusRegulation;
use App\Enums\TypePrestation;
use App\Enums\TypeRegulation;
use App\Enums\TypeVisitePrestation;
use App\Http\Requests\PrestationRequest;
use App\Mail\PatientResultCodeMail;
use App\Mail\PatientResultSecuredMail;
use App\Models\Acte;
use App\Models\ActeConsultant;
use App\Models\Assureur;
use App\Models\Caisse;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\ConsultantPrestationShare;
use App\Models\Consultation;
use App\Models\ConventionAssocie;
use App\Models\Examen;
use App\Models\FacturationAssurance;
use App\Models\Facture;
use App\Models\FactureAdjustmentHistory;
use App\Models\FactureAssociate;
use App\Models\FactureAssuranceByCentre;
use App\Models\Media;
use App\Models\OpsTblHospitalisation;
use App\Models\PatientAccessCode;
use App\Models\PatientResultArchive;
use App\Models\Prestation;
use App\Models\Prestationable;
use App\Models\PrestationCancellationCount;
use App\Models\PriseEnCharge;
use App\Models\Product;
use App\Models\RegulationMethod;
use App\Models\RendezVous;
use App\Models\ReportRecipient;
use App\Models\Result;
use App\Models\SessionElement;
use App\Models\Setting;
use App\Models\Soins;
use App\Models\SessionCaisse;
use App\Models\SpecialRegulation;
use App\Notifications\FactureAdjustedNotification;
use App\Notifications\SendRdvNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Exception;
use Spatie\Browsershot\Exceptions\CouldNotTakeBrowsershot;
use Symfony\Component\HttpFoundation\Response;
use Throwable;


/**
 * @permission_category Gestion des prestations
 * @permission_module Gestion des prestations
 * @permission_module Gestion du laboratoire
 */
class PrestationController extends Controller
{
    public function typePrestation()
    {
        return TypePrestation::toArray();
    }

    public function typeVisitePrestation()
    {
        return TypeVisitePrestation::toArray();
    }


    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::changeConsultant
     * @permission_desc Changer le consultant d'une prestation
     */
    public function changeConsultant(Request $request, string $id)
    {
        $auth = auth()->user();
        $request->validate([
            'consultant_id' => 'required|integer|exists:consultants,id',
        ]);

        $prestation = Prestation::find($id);

        if (!$prestation) {
            return response()->json([
                'message' => 'Prestation introuvable'
            ], 404);
        }

        $prestation->update([
            'consultant_id' => $request->consultant_id,
            'updated_by'          => $auth->id,
        ]);

        return response()->json([
            'message' => 'Consultant modifié avec succès'
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::index
     * @permission_desc Afficher la liste des prestations
     */
    public function index(Request $request)
    {
        $centreId = $request->header('centre');
        $prestationsQuery = Prestation::with([
            'createdBy:id,nom_utilisateur',
            'updatedBy:id,nom_utilisateur',
            'printer:id,nom_utilisateur',
            'validator:id,nom_utilisateur',
            'prelevate:id,nom_utilisateur',
            'deliverer:id,nom_utilisateur',
            'payableBy',
            'client',
            'client.sexe',
            'client.societe',
            'consultant',
            'consultant',
            'priseCharge',
            'priseCharge.assureur',
            'priseCharge.quotation',
            'actes',
            'soins',
            'consultations',
            'hospitalisations',
            'products',
            'examens',
            'examens.kbPrelevement',
            'examens.typePrelevement',
            'examens.paillasse',
            'examens.subFamilyExam',
            'examens.subFamilyExam.familyExam',
            'examens.elementPaillasses',
            'examens.elementPaillasses.group_populations',
            'examens.elementPaillasses.typeResult',
            'examens.elementPaillasses.catPredefinedList',
            'examens.elementPaillasses.parent',
            'examens.elementPaillasses.children',
            'centre',
            'factures',
            'factures.regulations',
            'factures.regulations.regulationMethod',
            'results',
            'results.elementPaillasse',
            'results.elementPaillasse.examen',
            'results.elementPaillasse.group_populations',
            'results.groupePopulation',
        ])
            ->where('centre_id', $centreId)
            ->when($request->filled('search'), function (Builder $query) use ($request) {
                $search = $request->input('search');
                $query->where(function (Builder $q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($clientQuery) use ($search) {
                            $clientQuery->where('nomcomplet_client', 'like', "%{$search}%")
                                ->orWhere('prenom_cli', 'like', "%{$search}%")
                                ->orWhere('secondprenom_cli', 'like', "%{$search}%")
                                ->orWhere('nom_cli', 'like', "%{$search}%");
                        })
                        ->orWhereHas('delivery_chanel', function ($channelQuery) use ($search) {
                            $channelQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%");
                        })
                        ->orWhereHas('consultant', function ($consultantQuery) use ($search) {
                            $consultantQuery->where('nom', 'like', "%{$search}%")
                                ->orWhere('prenom', 'like', "%{$search}%")
                                ->orWhere('ref', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%")
                                ->orWhere('nomcomplet', 'like', "%{$search}%");
                        })
                        ->orWhereHas('factures', function ($factureQuery) use ($search) {
                            $factureQuery->where('code', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%")
                                ->orWhere('sequence', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->input('client_id'), function ($query) use ($request) {
            $query->where('client_id', $request->input('client_id'));
        })
            ->when($request->input('consultant_id'), function ($query) use ($request) {
            $query->where('consultant_id', $request->input('consultant_id'));
        })
            ->when($request->input('type'), function ($query) use ($request) {
            $query->where('type', $request->input('type'));
        })
            ->when($request->input('mode_paiement'), function ($query) use ($request) {
            if ($request->input('mode_paiement') == 'client-tiers') {
                $query->whereNotNull('payable_by');
            }

            if ($request->input('mode_paiement') == 'assurance') {
                $query->whereNotNull('prise_charge_id');
            }

            if ($request->input('mode_paiement') == 'lui-meme') {
                $query->whereNull('payable_by')->whereNull('prise_charge_id');
            }
        })
            ->when($request->input('programmation_date_start') && $request->input('programmation_date_end'), function (Builder $query) use ($request) {
            $startDate = $request->input('programmation_date_start');
            $endDate = $request->input('programmation_date_end');
            if ($startDate && $endDate) {
                $query->whereBetween('programmation_date', [$startDate, $endDate]);
            }
        })
            ->when($request->input('order'), function (Builder $query) use ($request) {
            $query->orderBy($request->input('order')['column'], $request->input('order')['direction']);
        }, function (Builder $query) {
            $query->latest();
        })
            ->when($request->has('regulated'), function (Builder $query) use ($request) {
            if (is_array($request->input('regulated'))) {
                $query->whereIn('regulated', $request->input('regulated'));
            } else {
                $query->where('regulated', $request->input('regulated'));
            }
        })
            ->when($request->filled('type_visite'), function (Builder $query) use ($request) {
                $typeVisite = $request->input('type_visite');

                if (is_array($typeVisite)) {
                    $filtered = array_filter($typeVisite, fn ($v) => !is_null($v) && $v !== '');
                    if (!empty($filtered)) {
                        $query->whereIn('type_visite', $filtered);
                    }
                } else {
                    $query->where('type_visite', $typeVisite);
                }
            })
            ->when($request->input('factures_created_at'), function ($query) use ($request) {
            $query->whereHas('factures', function ($query) use ($request) {
                $query->whereDate('factures.created_at', $request->input('factures_created_at'));
            });
        })
            ->when($request->input('created_at'), function (Builder $query) use ($request) {
            $query->whereDate('created_at', $request->input('created_at'));
        })
            ->when($request->input('prelevement'), function (Builder $query) use ($request) {
            $query->whereHas('prestationables', function ($query) {
                $query->whereNull('prestationables.prelevements');
            })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])
                ->whereHas('factures', function ($query) {
                    $query->where('factures.type', 2);
                });
        })
            ->when($request->input('results'), function (Builder $query) use ($request) {
            $query->whereHas('prestationables', function ($query) use ($request) {
                $query->when($request->input("result_status"), function (Builder $query) use ($request) {
                    $query->whereIn('prestationables.status_examen', is_array($request->input("result_status")) ? $request->input("result_status") : [$request->input("result_status")])
                        ->when($request->input('state_null'), function (Builder $query) {
                            $query->orWhereNull('prestationables.status_examen');
                        });
                }, function (Builder $query) {
                    $query->whereNotNull('prelevements');
                });
            })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])
                ->when($request->input('paillasse'), function (Builder $query) use ($request) {
                    $query->whereHas('examens', function ($query) use ($request) {
                        $query->where('paillasse_id', $request->input('paillasse'));
                    });
                });
        })
            ->when($request->input('show_results'), function (Builder $query) use ($request) {
            $query->whereHas('prestationables', function ($query) use ($request) {
                $query->whereIn('status_examen', $request->input("states"));
            })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value]);
        })
            ->when($request->input('prestation_id'), function (Builder $query) use ($request) {
                $query->where('id', $request->input('prestation_id'));
            })
            ->when($request->input('prestation_id'), fn (Builder $builder) => $builder->where('id', $request->input('prestation_id')));

        $prestations = $prestationsQuery->clone()->paginate(
            perPage: $request->input('per_page', 25),
            page: $request->input('page', 1)
        );

        $anteririorResult = [];
        if ($request->input('show_results')) {
            $prestationIds = $prestations->pluck('id')->toArray();
            foreach ($prestations->items() as $prestation) {
                foreach ($prestation->examens as $examen) {
                    foreach ($examen->elementPaillasses as $elementPaillasse) {
                        $result = Result::query()
                            ->with([
                                'elementPaillasse',
                                'elementPaillasse.typeResult'
                            ])
                            ->where('created_at', '<', $prestation->created_at)
                            ->where('element_paillasse_id', $elementPaillasse->id)
                            ->whereNotIn('prestation_id', $prestationIds)
                            ->whereHas('prestation', function ($query) use ($prestation) {
                                $query->where('client_id', request()->input('client_id'));
                            })
                            ->latest()
                            ->first();

                        if ($result) {
                            $anteririorResult[] = [
                                'prestation_id' => $result->prestation_id,
                                'element_paillasse_id' => $elementPaillasse->id,
                                'result' => $result,
                            ];
                        }
                    }
                }
            }
        }


        return response()->json([
            'prestations' => $prestations,
            'regulation_methods' => RegulationMethod::all(),
            'anteririorResult' => $anteririorResult,
        ]);
    }


    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::cancel_prestation
     * @permission_desc Afficher l'historique des prestations annulées
     */
    public function cancel_prestation(Request $request)
    {
        $centreId = $request->header('centre');
        $prestationsQuery = Prestation::with([
            'createdBy:id,nom_utilisateur',
            'updatedBy:id,nom_utilisateur',
            'printer:id,nom_utilisateur',
            'validator:id,nom_utilisateur',
            'prelevate:id,nom_utilisateur',
            'deliverer:id,nom_utilisateur',
            'cancelled:id,nom_utilisateur',
            'payableBy',
            'client',
            'client.sexe',
            'client.societe',
            'consultant',
            'consultant',
            'priseCharge',
            'priseCharge.assureur',
            'priseCharge.quotation',
            'actes',
            'soins',
            'consultations',
            'hospitalisations',
            'products',
            'examens',
            'examens.kbPrelevement',
            'examens.typePrelevement',
            'examens.paillasse',
            'examens.subFamilyExam',
            'examens.subFamilyExam.familyExam',
            'examens.elementPaillasses',
            'examens.elementPaillasses.group_populations',
            'examens.elementPaillasses.typeResult',
            'examens.elementPaillasses.catPredefinedList',
            'examens.elementPaillasses.parent',
            'examens.elementPaillasses.children',
            'centre',
            'factures',
            'factures.regulations',
            'factures.regulations.regulationMethod',
            'results',
            'results.elementPaillasse',
            'results.elementPaillasse.examen',
            'results.elementPaillasse.group_populations',
            'results.groupePopulation',
        ])
            ->where('regulated', 3)
            ->where('centre_id', $centreId)
            ->when($request->filled('search'), function (Builder $query) use ($request) {
                $search = $request->input('search');
                $query->where(function (Builder $q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($clientQuery) use ($search) {
                            $clientQuery->where('nomcomplet_client', 'like', "%{$search}%")
                                ->orWhere('prenom_cli', 'like', "%{$search}%")
                                ->orWhere('secondprenom_cli', 'like', "%{$search}%")
                                ->orWhere('nom_cli', 'like', "%{$search}%");
                        })
                        ->orWhereHas('delivery_chanel', function ($channelQuery) use ($search) {
                            $channelQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%");
                        })
                        ->orWhereHas('consultant', function ($consultantQuery) use ($search) {
                            $consultantQuery->where('nom', 'like', "%{$search}%")
                                ->orWhere('prenom', 'like', "%{$search}%")
                                ->orWhere('ref', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%")
                                ->orWhere('nomcomplet', 'like', "%{$search}%");
                        })
                        ->orWhereHas('factures', function ($factureQuery) use ($search) {
                            $factureQuery->where('code', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%")
                                ->orWhere('sequence', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->input('client_id'), function ($query) use ($request) {
                $query->where('client_id', $request->input('client_id'));
            })
            ->when($request->input('consultant_id'), function ($query) use ($request) {
                $query->where('consultant_id', $request->input('consultant_id'));
            })
            ->when($request->input('type'), function ($query) use ($request) {
                $query->where('type', $request->input('type'));
            })
            ->when($request->input('mode_paiement'), function ($query) use ($request) {
                if ($request->input('mode_paiement') == 'client-tiers') {
                    $query->whereNotNull('payable_by');
                }

                if ($request->input('mode_paiement') == 'assurance') {
                    $query->whereNotNull('prise_charge_id');
                }

                if ($request->input('mode_paiement') == 'lui-meme') {
                    $query->whereNull('payable_by')->whereNull('prise_charge_id');
                }
            })
            ->when($request->input('programmation_date_start') && $request->input('programmation_date_end'), function (Builder $query) use ($request) {
                $startDate = $request->input('programmation_date_start');
                $endDate = $request->input('programmation_date_end');
                if ($startDate && $endDate) {
                    $query->whereBetween('programmation_date', [$startDate, $endDate]);
                }
            })
            ->when($request->input('order'), function (Builder $query) use ($request) {
                $query->orderBy($request->input('order')['column'], $request->input('order')['direction']);
            }, function (Builder $query) {
                $query->latest();
            })
            ->when($request->has('regulated'), function (Builder $query) use ($request) {
                if (is_array($request->input('regulated'))) {
                    $query->whereIn('regulated', $request->input('regulated'));
                } else {
                    $query->where('regulated', $request->input('regulated'));
                }
            })
            ->when($request->filled('type_visite'), function (Builder $query) use ($request) {
                $typeVisite = $request->input('type_visite');

                if (is_array($typeVisite)) {
                    $filtered = array_filter($typeVisite, fn ($v) => !is_null($v) && $v !== '');
                    if (!empty($filtered)) {
                        $query->whereIn('type_visite', $filtered);
                    }
                } else {
                    $query->where('type_visite', $typeVisite);
                }
            })
            ->when($request->input('factures_created_at'), function ($query) use ($request) {
                $query->whereHas('factures', function ($query) use ($request) {
                    $query->whereDate('factures.created_at', $request->input('factures_created_at'));
                });
            })
            ->when($request->input('created_at'), function (Builder $query) use ($request) {
                $query->whereDate('created_at', $request->input('created_at'));
            })
            ->when($request->input('prelevement'), function (Builder $query) use ($request) {
                $query->whereHas('prestationables', function ($query) {
                    $query->whereNull('prestationables.prelevements');
                })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])
                    ->whereHas('factures', function ($query) {
                        $query->where('factures.type', 2);
                    });
            })
            ->when($request->input('results'), function (Builder $query) use ($request) {
                $query->whereHas('prestationables', function ($query) use ($request) {
                    $query->when($request->input("result_status"), function (Builder $query) use ($request) {
                        $query->whereIn('prestationables.status_examen', is_array($request->input("result_status")) ? $request->input("result_status") : [$request->input("result_status")])
                            ->when($request->input('state_null'), function (Builder $query) {
                                $query->orWhereNull('prestationables.status_examen');
                            });
                    }, function (Builder $query) {
                        $query->whereNotNull('prelevements');
                    });
                })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])
                    ->when($request->input('paillasse'), function (Builder $query) use ($request) {
                        $query->whereHas('examens', function ($query) use ($request) {
                            $query->where('paillasse_id', $request->input('paillasse'));
                        });
                    });
            })
            ->when($request->input('show_results'), function (Builder $query) use ($request) {
                $query->whereHas('prestationables', function ($query) use ($request) {
                    $query->whereIn('status_examen', $request->input("states"));
                })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value]);
            })
            ->when($request->input('prestation_id'), function (Builder $query) use ($request) {
                $query->where('id', $request->input('prestation_id'));
            })
            ->when($request->input('prestation_id'), fn (Builder $builder) => $builder->where('id', $request->input('prestation_id')));

        $prestations = $prestationsQuery->clone()->paginate(
            perPage: $request->input('per_page', 25),
            page: $request->input('page', 1)
        );

        $anteririorResult = [];
        if ($request->input('show_results')) {
            $prestationIds = $prestations->pluck('id')->toArray();
            foreach ($prestations->items() as $prestation) {
                foreach ($prestation->examens as $examen) {
                    foreach ($examen->elementPaillasses as $elementPaillasse) {
                        $result = Result::query()
                            ->with([
                                'elementPaillasse',
                                'elementPaillasse.typeResult'
                            ])
                            ->where('created_at', '<', $prestation->created_at)
                            ->where('element_paillasse_id', $elementPaillasse->id)
                            ->whereNotIn('prestation_id', $prestationIds)
                            ->whereHas('prestation', function ($query) use ($prestation) {
                                $query->where('client_id', request()->input('client_id'));
                            })
                            ->latest()
                            ->first();

                        if ($result) {
                            $anteririorResult[] = [
                                'prestation_id' => $result->prestation_id,
                                'element_paillasse_id' => $elementPaillasse->id,
                                'result' => $result,
                            ];
                        }
                    }
                }
            }
        }


        return response()->json([
            'prestations' => $prestations,
            'regulation_methods' => RegulationMethod::all(),
            'anteririorResult' => $anteririorResult,
        ]);
    }

    /**
     * Affiche la liste des résultats journaliers (remis aujourd'hui).
     *
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::indexDeliveredToday
     * @permission_desc Afficher la liste des résultats journaliers
     */
    public function indexDeliveredToday(Request $request)
    {
        $prestationsQuery = Prestation::with([
            'createdBy:id,nom_utilisateur',
            'updatedBy:id,nom_utilisateur',
            'printer:id,nom_utilisateur',
            'validator:id,nom_utilisateur',
            'prelevate:id,nom_utilisateur',
            'deliverer:id,nom_utilisateur',
            'payableBy',
            'delivery_chanel',
            'client',
            'client.sexe',
            'client.societe',
            'consultant',
            'priseCharge',
            'priseCharge.assureur',
            'priseCharge.quotation',
            'actes',
            'soins',
            'consultations',
            'hospitalisations',
            'products',
            'examens',
            'examens.kbPrelevement',
            'examens.typePrelevement',
            'examens.paillasse',
            'examens.subFamilyExam',
            'examens.subFamilyExam.familyExam',
            'examens.elementPaillasses',
            'examens.elementPaillasses.group_populations',
            'examens.elementPaillasses.typeResult',
            'examens.elementPaillasses.catPredefinedList',
            'examens.elementPaillasses.parent',
            'examens.elementPaillasses.children',
            'centre',
            'factures',
            'factures.regulations',
            'factures.regulations.regulationMethod',
            'results',
            'results.elementPaillasse',
            'results.elementPaillasse.examen',
            'results.elementPaillasse.group_populations',
            'results.groupePopulation',
        ])
            ->when(
                !$request->boolean('show_all_dates')
                && !($request->filled('delivery_date_start') && $request->filled('delivery_date_end'))
                && !$request->filled('search'),
                function (Builder $query) {
                    $query->whereDate('result_delivered_at', today());
                }
            )

            ->when($request->filled('search'), function (Builder $query) use ($request) {
                $search = $request->input('search');
                $query->where(function (Builder $q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($clientQuery) use ($search) {
                            $clientQuery->where('nomcomplet_client', 'like', "%{$search}%")
                                ->orWhere('prenom_cli', 'like', "%{$search}%")
                                ->orWhere('secondprenom_cli', 'like', "%{$search}%")
                                ->orWhere('nom_cli', 'like', "%{$search}%");
                        })
                        ->orWhereHas('delivery_chanel', function ($channelQuery) use ($search) {
                            $channelQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%");
                        })
                        ->orWhereHas('consultant', function ($consultantQuery) use ($search) {
                            $consultantQuery->where('nom', 'like', "%{$search}%")
                                ->orWhere('prenom', 'like', "%{$search}%")
                                ->orWhere('ref', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%")
                                ->orWhere('nomcomplet', 'like', "%{$search}%");
                        })
                        ->orWhereHas('factures', function ($factureQuery) use ($search) {
                            $factureQuery->where('code', 'like', "%{$search}%")
                                ->orWhere('id', 'like', "%{$search}%")
                                ->orWhere('sequence', 'like', "%{$search}%");
                        });
                });
            })

            ->when($request->input('client_id'), function ($query) use ($request) {
                $query->where('client_id', $request->input('client_id'));
            })
            ->when($request->input('consultant_id'), function ($query) use ($request) {
                $query->where('consultant_id', $request->input('consultant_id'));
            })
            ->when($request->input('type'), function ($query) use ($request) {
                $query->where('type', $request->input('type'));
            })
            ->when($request->input('delivery_date_start') && $request->input('delivery_date_end'), function (Builder $query) use ($request) {
                $startDate = $request->input('delivery_date_start');
                $endDate = $request->input('delivery_date_end');
                if ($startDate && $endDate) {
                    $query->whereBetween('result_delivered_at', [$startDate, $endDate]);
                }
            })
            ->when($request->input('order'), function (Builder $query) use ($request) {
                $query->orderBy($request->input('order')['column'], $request->input('order')['direction']);
            }, function (Builder $query) {
                $query->orderByRaw('result_delivered_at IS NULL ASC, result_delivered_at ASC');
            })
            ->when($request->input('prelevement'), function (Builder $query) use ($request) {
                $query->whereHas('prestationables', function ($query) {
                    $query->whereNull('prestationables.prelevements');
                })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])
                    ->whereHas('factures', function ($query) {
                        $query->where('factures.type', 2);
                    });
            })
            ->when($request->input('results'), function (Builder $query) use ($request) {
                $query->whereHas('prestationables', function ($query) use ($request) {
                    $query->when($request->input("result_status"), function (Builder $query) use ($request) {
                        $query->whereIn('prestationables.status_examen', is_array($request->input("result_status")) ? $request->input("result_status") : [$request->input("result_status")])
                            ->when($request->input('state_null'), function (Builder $query) {
                                $query->orWhereNull('prestationables.status_examen');
                            });
                    }, function (Builder $query) {
                        $query->whereNotNull('prelevements');
                    });
                })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])
                    ->when($request->input('paillasse'), function (Builder $query) use ($request) {
                        $query->whereHas('examens', function ($query) use ($request) {
                            $query->where('paillasse_id', $request->input('paillasse'));
                        });
                    });
            })
            ->when($request->input('show_results'), function (Builder $query) use ($request) {
                $query->whereHas('prestationables', function ($query) use ($request) {
                    $query->whereIn('status_examen', $request->input("states"));
                })->whereIn('type', [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value]);
            })
            ->when($request->input('prestation_id'), function (Builder $query) use ($request) {
                $query->where('id', $request->input('prestation_id'));
            })
            ->where('centre_id', $request->header('centre'));

        $prestations = $prestationsQuery->clone()->paginate(
            perPage: $request->input('per_page', 25),
            page: $request->input('page', 1)
        );

        $anteririorResult = [];
        if ($request->input('show_results')) {
            $prestationIds = $prestations->pluck('id')->toArray();
            foreach ($prestations->items() as $prestation) {
                foreach ($prestation->examens as $examen) {
                    foreach ($examen->elementPaillasses as $elementPaillasse) {
                        $result = Result::query()
                            ->with([
                                'elementPaillasse',
                                'elementPaillasse.typeResult'
                            ])
                            ->where('created_at', '<', $prestation->created_at)
                            ->where('element_paillasse_id', $elementPaillasse->id)
                            ->whereNotIn('prestation_id', $prestationIds)
                            ->whereHas('prestation', function ($query) use ($prestation) {
                                $query->where('client_id', request()->input('client_id'));
                            })
                            ->latest()
                            ->first();

                        if ($result) {
                            $anteririorResult[] = [
                                'prestation_id' => $result->prestation_id,
                                'element_paillasse_id' => $elementPaillasse->id,
                                'result' => $result,
                            ];
                        }
                    }
                }
            }
        }

        return response()->json([
            'prestations' => $prestations,
            'anteririorResult' => $anteririorResult,
        ]);
    }

    private function checkUserPrestationsNotRegulated(int $userId, int $centreId)
    {
        $dateLimit = Carbon::now()->subDays(3)->startOfDay();
        $prestations = Prestation::where('created_by', $userId)
            ->whereNull('deleted_at')
            ->whereNull('cancelled_at')
            ->where(function ($query) {
                $query->whereNull('regulated')
                    ->orWhere('regulated', '!=', 3);
            })
            ->where('centre_id', $centreId)
            ->where('created_at', '>=', $dateLimit)
            ->whereDoesntHave('factures', function ($query) {
                $query->where('type', 2);
            })
            ->get();

        if ($prestations->isNotEmpty()) {
            $count = $prestations->count();
            $codes = $prestations->pluck('id')->implode(', ');

            return [
                'status' => false,
                'count' => $count,
                'codes' => $prestations->pluck('id')->values(),
                'message' => "Vous avez {$count} prestation(s) sans facture de type 2 sur les 3 derniers jours : {$codes}. Veuillez créer leurs factures avant de continuer."
            ];
        }

        return [
            'status' => true
        ];
    }
    private function checkClientHasPendingPrestation(int $clientId)
    {
        $pendingPrestations = Prestation::where('client_id', $clientId)
            ->where('regulated', 7)
            ->get();

        if ($pendingPrestations->isNotEmpty()) {
            $count = $pendingPrestations->count();
            $codes = $pendingPrestations->pluck('id')->implode(', ');

            return [
                'status' => false,
                'count' => $count,
                'codes' => $pendingPrestations->pluck('id')->values(),
                'message' => "Ce client a déjà {$count} prestation(s) en attente de confirmation (ID : {$codes}). Veuillez d'abord traiter ou confirmer ces prestations."
            ];
        }

        return [
            'status' => true
        ];
    }

    protected function processProductBatches(array $items, ?int $prestationId = null, bool $onlyValidate = false)
    {
        DB::transaction(function () use ($items, $prestationId, $onlyValidate) {
            foreach ($items as $item) {
                $productId = $item['product_id'] ?? $item['id'] ?? null;
                $quantityNeeded = floatval($item['quantity'] ?? $item['quantite'] ?? 0);
                $originalQuantityNeeded = $quantityNeeded;

                if (!$productId || $quantityNeeded <= 0) {
                    continue;
                }

                $product = \App\Models\Product::find($productId);

                if (!$product) {
                    throw new \Exception("Le produit demandé n'existe pas.", 404);
                }

                $productName = $product->name ?? "";
                $productRef = $product->ref ?? "";

                $isFacturable = $product->facturable ?? $product->is_facturable ?? true;
                if (!$isFacturable) {
                    throw new \Exception("Le produit : {$productName} (Réf: {$productRef}) n'est pas facturable.", 400);
                }

                if (isset($product->is_suspended) && $product->is_suspended) {
                    throw new \Exception("Le produit : {$productName} (Réf: {$productRef}) est suspendu.", 400);
                }

                if (isset($product->is_out_of_stock) && $product->is_out_of_stock) {
                    throw new \Exception("Le produit : {$productName} (Réf: {$productRef}) est épuisé.", 400);
                }

                $allowNegativeStock = $product->allow_negative_stock ?? false;

                $lots = \App\Models\LotProduit::where('id_produit', $productId)
                    ->where('quantite_actuelle', '>', 0)
                    ->orderBy('date_peremption', 'asc')
                    ->get();

                if ($lots->isEmpty()) {
                    if (!$allowNegativeStock) {
                        throw new \Exception("Aucun lot disponible pour le produit : {$productName} (Réf: {$productRef}).", 400);
                    }
                    continue;
                }

                $totalStockAvailable = $lots->sum('quantite_actuelle');

                foreach ($lots as $lot) {
                    if ($quantityNeeded <= 0) {
                        break;
                    }

                    $stockBefore = $lot->quantite_actuelle;

                    if ($lot->quantite_actuelle >= $quantityNeeded) {
                        $quantityTaken = $quantityNeeded;
                        $quantityNeeded = 0;
                    } else {
                        $quantityTaken = $lot->quantite_actuelle;
                        $quantityNeeded -= $lot->quantite_actuelle;
                    }

                    if (!$onlyValidate) {
                        $lot->quantite_actuelle -= $quantityTaken;
                        $lot->save();

                        DB::table('sortie_en_stock')->insert([
                            'lot_id'        => $lot->id,
                            'product_id'    => $productId,
                            'type'          => 'sall',
                            'quantity'      => $quantityTaken,
                            'stock_before'  => $stockBefore,
                            'stock_after'   => $lot->quantite_actuelle,
                            'prestation_id' => $prestationId,
                            'description'  => "Sortie stock via prestation (produits)",
                            'created_by'    => auth()->id(),
                            'updated_by'    => auth()->id(),
                            'created_at'    => now(),
                            'updated_at'    => now(),
                        ]);
                    }
                }
                if ($quantityNeeded > 0 && !$allowNegativeStock) {
                    throw new \Exception("Stock insuffisant pour le produit : {$productName} (Réf: {$productRef}). Demandé : {$originalQuantityNeeded}, Stock disponible : {$totalStockAvailable}.", 400);
                }
            }
        });
    }

    protected function checkCentreAndCaisse($request, $auth)
    {
        $centre = $request->header('centre');

        if (!$centre) {
            return response()->json([
                'message' => __("Vous devez vous connecter à un centre !")
            ], Response::HTTP_UNAUTHORIZED);
        }

        $caisse = Caisse::where('user_id', $auth->id)
            ->where('centre_id', $centre)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => __("Aucune caisse assignée à cet utilisateur pour ce centre !")
            ], Response::HTTP_FORBIDDEN);
        }

        if ($caisse->position === 'close') {
            return response()->json([
                'message' => __("Votre caisse est fermée ! Vous ne pouvez pas créer de prestation.")
            ], Response::HTTP_FORBIDDEN);
        }

        if ($caisse->position === 'in_pause') {
            return response()->json([
                'message' => __("Votre caisse est en pause ! Vous ne pouvez pas créer de prestation.")
            ], Response::HTTP_FORBIDDEN);
        }

        $centreModel = Centre::find($centre);
        $type = $request->input('type');

        if (in_array($type, [TypePrestation::ACTES->value, TypePrestation::PRODUITS->value, TypePrestation::SOINS->value, TypePrestation::CONSULTATIONS->value, TypePrestation::HOSPITALISATION->value])) {
            if ($centreModel->short_name !== 'CMGT') {
                return response()->json([
                    'message' => 'Cette prestation ne peut être créée que dans le Centre Médical.'
                ], Response::HTTP_BAD_REQUEST);
            }
        }

        if (in_array($type, [TypePrestation::LABORATOIR->value, TypePrestation::CAMPAGNE->value])) {
            if (!in_array($centreModel->short_name, ['GTLABO', 'ancienne-mairie-tsinga'])) {
                return response()->json([
                    'message' => 'Cette prestation ne peut être créée que dans les Centres GTLABO ou à l\'ANCIENNE MAIRIE TSINGA.'
                ], Response::HTTP_BAD_REQUEST);
            }
        }

        $request->attributes->set('caisse', $caisse);
        return $centre;
    }

    /**
     * Calcule la date de rendu des résultats basée sur la durée maximale des examens.
     * Règle : Date du jour + durée maximale - 1
     *
     * @param array $examens
     * @return \Carbon\Carbon
     */
    private function calculateResultDeliveryDate(array $examens): \Carbon\Carbon
    {
        $maxDays = 0;

        foreach ($examens as $item) {
            $examen = \App\Models\Examen::find($item['id']);

            if ($examen && $examen->renderer_duration > $maxDays) {
                $maxDays = (int) $examen->renderer_duration;
            }
        }

        if ($maxDays > 0) {
            return now()->addDays($maxDays - 1);
        }
        return now();
    }

    /**
     * @param PrestationRequest $request
     * @return JsonResponse
     *
     * @permission PrestationController::store
     * @permission_desc Enregistrer une prestation
     * @throws \Throwable
     */
    public function store(PrestationRequest $request)
    {
        $auth = auth()->user();


        $centre = $request->header('centre');

        $check = $this->checkUserPrestationsNotRegulated($auth->id, $centre);

        if (!$check['status']) {
            return response()->json([
                'message' => $check['message'],
                'codes' => $check['codes']
            ], Response::HTTP_FORBIDDEN);
        }

        if (!$centre) {
            return response()->json([
                'message' => __("Vous devez vous connecter à un centre !")
            ], Response::HTTP_UNAUTHORIZED);
        }

        $centre = $this->checkCentreAndCaisse($request, $auth);
        if ($centre instanceof \Illuminate\Http\JsonResponse) {
            return $centre;
        }

        $caisse = $request->attributes->get('caisse');

        $data = array_merge($request->validated(), [
            'centre_id' => $centre,
            'caisse_id' => $caisse?->id,
        ]);

        if (!empty($data['client_id'])) {
            $checkPending = $this->checkClientHasPendingPrestation($data['client_id'], $centre);
            if (!$checkPending['status']) {
                return response()->json([
                    'message' => $checkPending['message'],
                    'codes' => $checkPending['codes']
                ], Response::HTTP_CONFLICT);
            }
        }

        DB::beginTransaction();
        try {
            if ($errorConflit = $request->validateRdvDate()) {
                return response()->json($errorConflit, Response::HTTP_CONFLICT);
            }

            $data = $this->getDataForPriseEnCharge($request, $data);

            if ((string)$request->input('type') === (string)TypePrestation::LABORATOIR->value && $request->has('examens')) {
                $calculatedDate = $this->calculateResultDeliveryDate($request->input('examens'));
                $data['result_delivered_at'] = $calculatedDate;
            }

            if ($data['payable_by']) {
                $convention = ConventionAssocie::query()
                    ->whereClientId($data['payable_by'])
                    ->where('start_date', '<=', now())
                    ->where('end_date', '>=', now())
                    ->whereColumn('amount', '<=', 'amount_max')
                    ->first();

                if ($convention && ($convention->amount + $data['amount']) > $convention->amount_max) {
                    throw new \Exception('Le plafond de la convention est dépassé de : ' . $convention->amount + $data['amount'] - $convention->amount_max . "FCFA", 400);
                }

                $data['convention_id'] = $convention->id;
            }

            $prestation = Prestation::create(\Arr::except($data, ['payable_by_file_update', 'payable_by_file', 'actes', 'amount_pc', 'amount_remise', 'amount']));
            if (empty($prestation->result_delivered_at) && (string)$request->input('type') === (string)TypePrestation::LABORATOIR->value && $request->has('examens')) {
                $prestation->result_delivered_at = $this->calculateResultDeliveryDate($request->input('examens'));
                $prestation->save();
            }

            $this->attachElementWithPrestation($request, $prestation);

            if (in_array($data['regulated'], [2, 8]) || $data['payable_by']) {
                save_facture($prestation, $centre, 2);
            }

            if ($data['payable_by'] && $request->file('payable_by_file')) {
                upload_media(
                    model: $prestation,
                    file: $request->file('payable_by_file'),
                    name: 'prestations-client-associate',
                    disk: 'public',
                    path: 'prestations/client-associate',
                    filename: $prestation->client->ref_cli . "-" . $prestation->id,
                );
            }
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error($e->getMessage());
            return response()->json([
                'message' => $e->getMessage()
            ], $e->getCode() === 0 ? Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_BAD_REQUEST);
        }
        DB::commit();

        return response()->json([
            'message' => __("Prestation ajoutée avec succès !")
        ]);
    }

    /**
     * @param Prestation $prestation
     * @return JsonResponse
     */
    public function show(Prestation $prestation)
    {
        return response()->json([
            'prestation' => $prestation->load([
                'payableBy',
                'printer:id,nom_utilisateur',
                'validator:id,nom_utilisateur',
                'client',
                'delivery_chanel',
                'consultant',
                'consultant.disponibilites',
                'priseCharge',
                'priseCharge.assureur',
                'priseCharge.quotation',
                'actes',
                'soins',
                'consultations',
                'medias',
                'hospitalisations',
                'products',
                'examens',
                'examens.kbPrelevement',
                'examens.typePrelevement',
                'examens.paillasse',
                'examens.subFamilyExam',
                'examens.subFamilyExam.familyExam',
                'examens.elementPaillasses',
                'examens.elementPaillasses.group_populations',
                'examens.elementPaillasses.typeResult',
            ])
        ]);
    }

    /**
     * @param PrestationRequest $request
     * @param Prestation $prestation
     * @return JsonResponse
     *
     * @permission PrestationController::update
     * @permission_desc Modifier une prestation
     * @throws \Throwable
     */
    public function update(PrestationRequest $request, Prestation $prestation)
    {
        $auth = auth()->user();
        $centre = $request->header('centre');

        if (!$centre) {
            return response()->json([
                'message' => __("Vous devez vous connecter à un centre !")
            ], Response::HTTP_UNAUTHORIZED);
        }

        $centre = $this->checkCentreAndCaisse($request, $auth);
        if ($centre instanceof \Illuminate\Http\JsonResponse) {
            return $centre;
        }
        $caisse = $request->attributes->get('caisse');

        $freshPrestation = Prestation::find($prestation->id);

        $typeValue = $freshPrestation->type instanceof TypePrestation
            ? $freshPrestation->type->value
            : $freshPrestation->type;

        if (
            $typeValue == TypePrestation::LABORATOIR->value &&
            $freshPrestation->state_examen > 2 &&
            $freshPrestation->state_examen !== 12
        ) {
            return response()->json([
                'message' => __("Impossible de modifier cette prestation car certains examens de laboratoire ont déjà été validés ou traités !")
            ], Response::HTTP_FORBIDDEN);
        }

        DB::beginTransaction();
        try {
            if ($errorConflit = $request->validateRdvDate($prestation->id)) {
                return response()->json($errorConflit, Response::HTTP_CONFLICT);
            }

            $data = $request->validated();
            $data['centre_id'] = $centre;
            $data['updated_by'] = $auth->id ?? null;
            $data['caisse_id'] = $caisse?->id ?? $prestation->caisse_id;
            if ($prestation->recommended_by_doctor) {
                $data['is_updated'] = true;
            }

            $data = $this->getDataForPriseEnCharge($request, $data);

            if ((string)$request->input('type') === (string)TypePrestation::LABORATOIR->value && $request->has('examens')) {
                $calculatedDate = $this->calculateResultDeliveryDate($request->input('examens'));
                $data['result_delivered_at'] = $calculatedDate;
            }

            if (isset($data['payable_by']) && $data['payable_by']) {
                $convention = ConventionAssocie::query()
                    ->whereClientId($data['payable_by'])
                    ->where('start_date', '<=', now())
                    ->where('end_date', '>=', now())
                    ->whereColumn('amount', '<=', 'amount_max')
                    ->first();

                if ($convention && ($convention->amount + $data['amount']) > $convention->amount_max) {
                    throw new \Exception('Le plafond de la convention est dépassé de : ' . ($convention->amount + $data['amount'] - $convention->amount_max) . " FCFA", 400);
                }

                if ($convention) {
                    $data['convention_id'] = $convention->id;
                }
            }

            $prestation->update($data);
            if (empty($prestation->result_delivered_at) && (string)$request->input('type') === (string)TypePrestation::LABORATOIR->value && $request->has('examens')) {
                $prestation->result_delivered_at = $this->calculateResultDeliveryDate($request->input('examens'));
                $prestation->save();
            }
            if ($prestation->factures()->count()) {
                $prestation->factures()->delete();
            }
            $this->attachElementWithPrestation($request, $prestation, true);

            if (isset($data['payable_by']) && $data['payable_by'] && $request->file('payable_by_file')) {
                upload_media(
                    model: $prestation,
                    file: $request->file('payable_by_file'),
                    name: 'prestations-client-associate',
                    disk: 'public',
                    path: 'prestations/client-associate',
                    filename: $prestation->client->ref_cli . "-" . $prestation->id,
                    update: $prestation->medias()->where('name', 'prestations-client-associate')->first()
                );
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], $e->getCode() === 0 ? Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_BAD_REQUEST);
        }
        DB::commit();

        return response()->json([
            'message' => __("Prestation modifiée avec succès !")
        ]);
    }

    /**
     * @param PrestationRequest $request
     * @param Prestation $prestation
     * @return JsonResponse
     *
     * @permission PrestationController::destroy
     * @permission_desc Supprimer une prestation
     * @throws \Throwable
     */
    public function destroy(Request $request, Prestation $prestation)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        $request->validate([
            'reason_for_delete' => 'required|string',
        ]);

        DB::beginTransaction();
        try {
            $prestation->reason_for_delete = $request->reason_for_delete;
            $prestation->save();
            $prestation->delete();

            foreach ($prestation->factures as $facture) {

                foreach ($facture->sessionElements as $element) {
                    $sessionCaisse = SessionCaisse::where('caisse_id', $element->caisse_id)
                        ->where('centre_id', $centreId)
                        ->where('etat', 'OUVERTE')
                        ->first();

                    if ($sessionCaisse) {
                        $sessionCaisse->decrement('solde', $element->montant);
                        $sessionCaisse->decrement('current_sold', $element->montant);
                        $sessionCaisse->decrement('sold_without_small_change', $element->montant);
                    }
                    $element->update(['is_deleted' => true]);
                    $element->delete();
                }

                foreach ($facture->regulations as $regulation) {
                    $regulation->delete();
                }

                $facture->delete();
            }

            DB::commit();

            return response()->json([
                'message' => __("Prestation supprimée, factures annulées et solde de caisse mis à jour avec succès !")
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => "Erreur lors de la suppression : " . $e->getMessage()
            ], 500);
        }
    }

    /**
     * @param PrestationRequest $request
     * @param Prestation $prestation
     * @return JsonResponse
     *
     * @permission PrestationController::cancel
     * @permission_desc Annuler une prestation
     * @throws \Throwable
     */
    public function cancel(Request $request, Prestation $prestation)
    {
        $auth = $request->user() ?? auth()->user();
        $centreId = $request->header('centre') ?? $prestation->centre_id;

        $request->validate([
            'reason_or_cancel' => 'required|string|max:1000',
        ]);

        if (!$auth) {
            return response()->json([
                'message' => __('Utilisateur non authentifié.')
            ], 401);
        }

        $prestationDateRaw = $prestation->created_at;
        if ($prestationDateRaw && Carbon::parse($prestationDateRaw)->startOfDay()->lt(now()->startOfDay())) {
            return response()->json([
                'message' => __("Impossible d'annuler une prestation antérieure à la date d'aujourd'hui.")
            ], 422);
        }

        DB::beginTransaction();

        try {
            $lockedPrestation = Prestation::with([
                'factures.sessionElements',
                'factures.regulations',
            ])
                ->whereKey($prestation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPrestation->cancelled_at) {
                DB::rollBack();
                return response()->json([
                    'message' => __('Cette prestation est déjà annulée.')
                ], 422);
            }

            $now = now();

            $lockedPrestation->update([
                'regulated'        => 3,
                'reason_or_cancel' => $request->reason_or_cancel,
                'cancelled_by'     => $auth->id,
                'cancelled_at'     => $now,
                'updated_by' => $auth->id,
            ]);

            foreach ($lockedPrestation->factures as $facture) {
                foreach ($facture->sessionElements as $element) {
                    $sessionCaisse = SessionCaisse::where('id', $element->session_id)
                        ->where('caisse_id', $element->caisse_id)
                        ->where('centre_id', $element->centre_id ?? $centreId)
                        ->where('etat', SessionCaisseStatus::OUVERTE->value)
                        ->lockForUpdate()
                        ->first();

                    if (!$sessionCaisse) {
                        $sessionCaisse = SessionCaisse::where('caisse_id', $element->caisse_id)
                            ->where('centre_id', $element->centre_id ?? $centreId)
                            ->where('etat', SessionCaisseStatus::OUVERTE->value)
                            ->latest('ouverture_ts')
                            ->lockForUpdate()
                            ->first();
                    }

                    if ($sessionCaisse) {
                        $isPriorElement = $element->status === SessionElementStatus::SOLDE_FACTURE_ANTERIEURE->value;

                        if ($isPriorElement) {
                            $sessionCaisse->decrement('amount_account', $element->montant);
                        } else {
                            $sessionCaisse->decrement('solde', $element->montant);
                            $sessionCaisse->decrement('current_sold', $element->montant);
                            $sessionCaisse->decrement('sold_without_small_change', $element->montant);
                        }
                    }

                    $element->update([
                        'is_deleted' => true,
                        'updated_by' => $auth->id,
                    ]);
                    $element->delete();
                }

                foreach ($facture->regulations as $regulation) {
                    $regulation->delete();
                }

                $facture->delete();
            }

            $stat = PrestationCancellationCount::withTrashed()
                ->where('user_id', $auth->id)
                ->where('centre_id', $centreId)
                ->lockForUpdate()
                ->first();

            if (!$stat) {
                $stat = PrestationCancellationCount::create([
                    'user_id'           => $auth->id,
                    'centre_id'         => $centreId,
                    'cancel_count'      => 1,
                    'last_cancelled_at' => $now,
                    'created_by'        => $auth->id,
                    'updated_by'        => $auth->id,
                ]);
            } else {
                if ($stat->trashed()) {
                    $stat->restore();
                }

                $stat->increment('cancel_count');
                $stat->update([
                    'last_cancelled_at' => $now,
                    'updated_by'        => $auth->id,
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => __('Prestation annulée, factures annulées et solde de caisse mis à jour avec succès !'),
                'data'    => $lockedPrestation->fresh(['factures']),
                'stats'   => $stat->fresh(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'message' => "Erreur lors de l'annulation : " . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @param Prestation $prestation
     * @param Request $request
     * @return JsonResponse
     * @throws \Throwable
     *
     * @permission PrestationController::saveFacture
     * @permission_desc Enregistrer une facture
     */
    public function saveFacture(Prestation $prestation, Request $request)
    {
        $auth = auth()->user();
        $request->validate([
            'proforma' => 'required|in:1,2',
        ]);

        if ($prestation->regulated == 2) {
            return response()->json([
                'message' => __("Cette prestation est déjà réglée !")
            ], Response::HTTP_BAD_REQUEST);
        }

        $centre = (int) $request->header('centre');

        if ((int) $prestation->centre_id !== $centre) {
            return response()->json([
                'message' => "Cette prestation n'appartient pas à ce centre"
            ], 403);
        }

        DB::beginTransaction();
        try {
            $facture = save_facture($prestation, $centre, $request->input('proforma'));

            $prestation->update([
                'regulated' => 5,
                'consultant_amount_status' => $prestation->consultant_amount_status === 'pending'
                    ? 'available'
                    : $prestation->consultant_amount_status,
            ]);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            return response()->json([
                'message' => $th->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }

        return response()->json([
            'message' => "Facture enregistrée avec succès !",
            'facture' => $facture->load(['regulations'])
        ]);
    }

    /**
     * @param Prestation $prestation
     * @param Request $request
     *
     * @return JsonResponse
     * @permission PrestationController::changeState
     * @permission_desc Changer l’état d’une prestation
     */
    public function changeState(Prestation $prestation, Request $request)
    {
        $request->validate([
            'state' => 'required|in:1,2,3',
        ]);

        $prestation->update(['regulated' => $request->state]);

        return response()->json([
            'message' => __("L'état de la prestation a été modifié avec succès !")
        ], 202);
    }

    public function scopeFilterAllPaid(
        Builder $query,
                $startDate,
                $endDate,
                $assurance = null,
                $payableBy = null
    ): Builder {
        $centreId = request()->header('centre');
        $regulatedValues = $assurance ? [5, 2,9] : [6];

        $factureFilter = function ($q) use ($startDate, $endDate, $regulatedValues) {
            $q->where('factures.type', 2)
                ->whereIn('factures.state', $regulatedValues)
                ->whereBetween('factures.regulated_at', [$startDate, $endDate])
                ->orderBy('factures.regulated_at', 'asc');
        };

        return $query->where('prestations.centre_id', $centreId)
            ->whereHas('factures', $factureFilter)
            ->with([
                'factures' => $factureFilter,
                'actes', 'soins', 'consultations', 'hospitalisations',
                'products', 'examens', 'client', 'priseCharge.assureur', 'payableBy',
            ])
            ->when($assurance, fn ($q) => $q->whereHas('priseCharge.assureur', fn ($q) => $q->where('id', $assurance)))
            ->when($payableBy, fn ($q) => $q->where('prestations.payable_by', $payableBy));
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::getFacturesPaid
     * @permission_desc Afficher les factures déja réglées par assurance et client associé sur une période
     */
    public function getFacturesPaid(Request $request)
    {
        $request->validate([
            'assurance' => ['nullable', 'exists:assureurs,id'],
            'payable_by' => ['nullable', 'exists:clients,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
        ]);

        return $this->buildPaidFacturesResponse(
            request: $request,
            assurance: $request->input('assurance'),
            payableBy: $request->input('payable_by')
        );
    }

    private function buildPaidFacturesResponse(
        Request $request,
                $assurance = null,
                $payableBy = null
    ): JsonResponse {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $centreId = $request->header('centre');
        $regulatedValues = $assurance ? [5, 2] : [6];

        $prestations = $this->scopeFilterAllPaid(
            Prestation::query(),
            startDate: $startDate,
            endDate: $endDate,
            assurance: $assurance,
            payableBy: $payableBy
        )->paginate(
            perPage: $request->input('per_page', 25),
            page: $request->input('page', 1)
        );

        $column = $assurance ? 'amount_pc' : 'amount_client';

        $totalAmount = DB::table('factures')
            ->join('prestations', 'factures.prestation_id', '=', 'prestations.id')
            ->where('factures.type', 2)
            ->whereIn('factures.state', $regulatedValues)
            ->whereBetween('factures.regulated_at', [$startDate, $endDate])
            ->where('prestations.centre_id', $centreId)
            ->when($payableBy, fn ($q) => $q->where('prestations.payable_by', $payableBy))
            ->when($assurance, function ($q) use ($assurance) {
                return $q->join('prise_en_charges', 'prestations.prise_charge_id', '=', 'prise_en_charges.id')
                    ->where('prise_en_charges.assureur_id', $assurance);
            })
            ->selectRaw("SUM(factures.$column) / 100 as total")
            ->value('total');

        return response()->json([
            'prestations' => $prestations,
            'total_amount' => round($totalAmount ?? 0, 2),
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::getFacturesInProgress
     * @permission_desc Récupérer les factures non réglées par assurance et éffectué la ventilation
     */
    public function getFacturesInProgress(Request $request)
    {
        $request->validate([
            'assurance' => ['nullable', 'exists:assureurs,id'],
            'payable_by' => ['nullable', 'exists:clients,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
        ]);

        $prestations = Prestation::filterInProgress(
            startDate: $request->input('start_date'),
            endDate: $request->input('end_date'),
            assurance: $request->input('assurance'),
            payableBy: $request->input('payable_by'),
            search: $request->input('search')
        )->paginate(
            perPage: $request->input('per_page', 25),
            page: $request->input('page', 1)
        );

        $column = $request->input('assurance') ? 'amount_pc' : 'amount_client';

        $totalAmount = DB::table('factures')
            ->join('prestations', 'factures.prestation_id', '=', 'prestations.id')
            ->where('factures.type', 2)
            ->whereIn('factures.state', [StateFacture::IN_PROGRESS->value,StateFacture::CREATE->value,StateFacture::SETTLEMENT_PENDING->value])
            ->whereBetween('factures.date_fact', [$request->input('start_date'), $request->input('end_date')])
            ->where('prestations.centre_id', $request->header('centre'))
            ->when($request->input('assurance'), function($q) use ($request) {
                return $q->join('prise_en_charges', 'prestations.prise_charge_id', '=', 'prise_en_charges.id')
                    ->where('prise_en_charges.assureur_id', $request->input('assurance'));
            })
            ->when($request->input('payable_by'), fn($q) => $q->where('prestations.payable_by', $request->input('payable_by')))
            ->selectRaw("SUM(factures.$column) / 100 as total")
            ->value('total');

        return response()->json([
            'prestations' => $prestations,
            'regulation_methods' => RegulationMethod::all(),
            'total_amount' => round($totalAmount ?? 0, 2)
        ]);
    }

    public function calculateFactureAmounts(Request $request)
    {
        $request->validate([
            'factures' => 'required|array',
            'factures.*.id' => 'required|exists:factures,id',
            'factures.*.amount_init' => 'required|numeric|min:1',
            'factures.*.plurata' => 'required|numeric|min:1',
            'factures.*.montant_consteste' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
        ]);

        $factures = collect($request->input('factures'));
        $totalAmount = $request->input('total_amount');

        $filledFactures = $factures
            ->filter(fn($f) => isset($f['montant_consteste']) && $f['montant_consteste'] > 0)
            ->keyBy('id');

        if ($filledFactures->count() === 1) {
            $fullId = $filledFactures->keys()->first();

            $facturesCalculated = $factures->map(function($f) use ($fullId, $totalAmount) {
                $montant_consteste = ($f['id'] == $fullId) ? $totalAmount : 0;

                return [
                    'id' => $f['id'],
                    'amount_init' => $f['amount_init'],
                    'plurata' => round($f['plurata'], 2),
                    'montant_consteste' => round($montant_consteste, 2),
                    'restant' => round($f['amount_init'] - $montant_consteste, 2),
                ];
            });
        } else {
            $reste = $totalAmount - $filledFactures->sum('montant_consteste');
            $totalInitNonFilled = $factures
                ->filter(fn($f) => !isset($filledFactures[$f['id']]))
                ->sum('amount_init');

            $facturesCalculated = $factures->map(function($f) use ($filledFactures, $totalAmount, $factures) {
                if (isset($filledFactures[$f['id']])) {
                    //
                    $montant_consteste = round($filledFactures[$f['id']]['montant_consteste'], 2);
                } else {
                    $totalInitNonFilled = $factures->filter(fn($x) => !isset($filledFactures[$x['id']]))->sum('amount_init');
                    $reste = max($totalAmount - $filledFactures->sum('montant_consteste'), 0);

                    $montant_consteste = $totalInitNonFilled > 0
                        ? round(($f['amount_init'] / $totalInitNonFilled) * $reste, 2)
                        : 0;
                }

                return [
                    'id' => $f['id'],
                    'amount_init' => $f['amount_init'],
                    'plurata' => round($f['plurata'], 2),
                    'montant_consteste' => $montant_consteste,
                    'restant' => round($f['amount_init'] - $montant_consteste, 2),
                ];
            });
        }

        return response()->json([
            'factures' => $facturesCalculated,
            'total_consteste' => round($facturesCalculated->sum('montant_consteste'), 2),
            'total_restant' => round($facturesCalculated->sum('restant'), 2),
        ]);
    }

    protected function attachElementWithPrestation(PrestationRequest $request, Prestation $prestation, bool $update = false)
    {
        $prestationDuration = Setting::where('key', 'rdv_duration')->first()->value;

        if ($update) {
            $prestation->appointments()->delete();
        }

        switch ($request->type) {
            case TypePrestation::ACTES->value:
                if ($update) {
                    $prestation->actes()->detach();
                }

                $hasPriseEnCharge = !empty($prestation->priseCharge)
                    || !empty($prestation->prise_en_charge_id)
                    || (float) ($prestation->amount_pc ?? 0) > 0;
                $hasPayableBy = !empty($prestation->payable_by)
                    || !empty($prestation->convention_id);

                $consultantId = $request->input('consultant_id');
                $consultant = $consultantId ? Consultant::find($consultantId) : null;

                $consultantCanReceiveCommission = (bool) ($consultant?->is_used_commission ?? false);
                $commissionAssignedOnly = (bool) ($consultant?->commission_assigned_only ?? false);

                $isEligibleForCommission = !$hasPriseEnCharge
                    && !$hasPayableBy
                    && $consultantCanReceiveCommission;

                $isSpecial = (bool) ($prestation->is_special ?? $request->boolean('is_special'));
                $context = CommissionContext::fromSpecial($isSpecial);

                $consultantShare = $isEligibleForCommission
                    ? (ConsultantPrestationShare::where('consultant_id', $consultantId)
                        ->where('prestation_type_id', TypePrestation::ACTES->value)
                        ->where('context', $context->value)
                        ->where('is_active', true)
                        ->first()
                        ?? ConsultantPrestationShare::where('consultant_id', $consultantId)
                            ->where('prestation_type_id', TypePrestation::ACTES->value)
                            ->where('context', CommissionContext::STANDARD->value)
                            ->where('is_active', true)
                            ->first())
                    : null;

                $calcType = CommissionCalculationType::tryFrom((string) ($consultantShare?->calculation_type ?? ''))
                    ?? CommissionCalculationType::FIXED;

                $items = $request->post('actes', []);
                $itemIds = array_values(array_filter(array_map(
                    fn ($item) => !empty($item['id']) ? (int) $item['id'] : null,
                    $items
                )));

                $actesById = !empty($itemIds)
                    ? Acte::whereIn('id', $itemIds)->get()->keyBy('id')
                    : collect();

                $assignedActeIds = ($isEligibleForCommission && $commissionAssignedOnly && !empty($itemIds))
                    ? ActeConsultant::where('consultant_id', $consultantId)
                        ->whereIn('acte_id', $itemIds)
                        ->pluck('acte_id')
                        ->map(fn ($id) => (int) $id)
                        ->flip()
                        ->all()
                    : [];

                $totalConsultantAmount = 0.0;
                $globalStatus = CommissionStatus::CANCELLED;

                foreach ($items as $item) {
                    $acteId = !empty($item['id']) ? (int) $item['id'] : null;
                    $acte = $acteId ? $actesById->get($acteId) : null;

                    $pu = (float) ($item['pu'] ?? 0);
                    $b = (float) ($item['b'] ?? 0);
                    $kModulateur = (float) ($item['k_modulateur'] ?? 0);
                    $quantity = max(1, (int) ($item['quantity'] ?? 1));
                    $remise = (float) ($item['remise'] ?? 0);

                    $finalPu = (!empty($item['pu']) && (float) $item['pu'] > 0)
                        ? (float) $item['pu']
                        : ($prestation->priseCharge ? ($b * $kModulateur) : $pu);

                    $consultantAmount = 0.0;
                    $status = CommissionStatus::CANCELLED;

                    if ($isEligibleForCommission) {
                        $isUsedForCommission = filter_var(
                            data_get($item, 'is_used_for_commission', $acte?->is_used_for_commission),
                            FILTER_VALIDATE_BOOLEAN
                        );

                        $isAssignedToConsultant = !$commissionAssignedOnly
                            || ($acteId !== null && isset($assignedActeIds[$acteId]));

                        if ($isUsedForCommission && $isAssignedToConsultant && $consultantShare) {
                            $baseAmount = round(($finalPu * $quantity) * (1 - min($remise, 100) / 100), 2);
                            $fixedAmount = $consultantShare->price !== null
                                ? (float) $consultantShare->price * $quantity
                                : null;

                            $consultantAmount = $calcType->calculate(
                                $baseAmount,
                                $fixedAmount,
                                $consultantShare->share_rate !== null ? (float) $consultantShare->share_rate : null
                            );

                            $status = CommissionStatus::PENDING;
                            $globalStatus = CommissionStatus::PENDING;
                        }
                    }

                    $prestation->actes()->attach($item['id'], [
                        'remise' => $item['remise'] ?? 0,
                        'quantity' => $quantity,
                        'date_rdv' => $item['date_rdv'],
                        'date_rdv_end' => Carbon::createFromTimeString($item['date_rdv'])->addMinutes((int) $prestationDuration),
                        'b' => $b,
                        'k_modulateur' => $kModulateur,
                        'pu' => $finalPu,
                        'consultant_amount' => $consultantAmount,
                        'consultant_amount_status' => $status->value,
                        'day_of_week' => $item['day_of_week'] ?? null,
                    ]);

                    $totalConsultantAmount += $consultantAmount;
                    $this->createRdv($prestation, $consultantId, $request->input('client_id'), $item['date_rdv']);
                }

                if ($isEligibleForCommission) {
                    $prestation->update([
                        'consultant_amount' => round($totalConsultantAmount, 2),
                        'consultant_amount_status' => $globalStatus->value,
                    ]);
                }
                break;
            case TypePrestation::SOINS->value:
                if ($update) {
                    $prestation->soins()->detach();
                }

                $hasPriseEnCharge = !empty($prestation->priseCharge)
                    || !empty($prestation->prise_en_charge_id)
                    || (float) ($prestation->amount_pc ?? 0) > 0;
                $hasPayableBy = !empty($prestation->payable_by)
                    || !empty($prestation->convention_id);
                $isEligibleForCommission = !$hasPriseEnCharge && !$hasPayableBy;

                $consultantId = $request->input('consultant_id');
                $isSpecial = (bool) ($prestation->is_special ?? $request->boolean('is_special'));
                $context = CommissionContext::fromSpecial($isSpecial);

                $consultantShare = $isEligibleForCommission
                    ? (ConsultantPrestationShare::where('consultant_id', $consultantId)
                        ->where('prestation_type_id', TypePrestation::SOINS->value)
                        ->where('context', $context->value)
                        ->where('is_active', true)
                        ->first()
                        ?? ConsultantPrestationShare::where('consultant_id', $consultantId)
                            ->where('prestation_type_id', TypePrestation::SOINS->value)
                            ->where('context', CommissionContext::STANDARD->value)
                            ->where('is_active', true)
                            ->first())
                    : null;

                $calcType = CommissionCalculationType::tryFrom((string) ($consultantShare?->calculation_type ?? ''))
                    ?? CommissionCalculationType::FIXED;

                $totalConsultantAmount = 0.0;
                $globalStatus = CommissionStatus::CANCELLED;

                foreach ($request->post('soins', []) as $item) {
                    $pu = (float) ($item['pu'] ?? 0);
                    $nbrDays = max(1, (int) ($item['nbr_days'] ?? 1));
                    $remise = (float) ($item['remise'] ?? 0);
                    $soin = !empty($item['id']) ? Soins::find($item['id']) : null;

                    $consultantAmount = 0.0;
                    $status = CommissionStatus::CANCELLED;

                    if ($isEligibleForCommission) {
                        $isUsedForCommission = filter_var(
                            data_get($item, 'is_used_for_commission', $soin?->is_used_for_commission),
                            FILTER_VALIDATE_BOOLEAN
                        );

                        if ($isUsedForCommission && $consultantShare) {
                            $baseAmount = round(($pu * $nbrDays) * (1 - min($remise, 100) / 100), 2);
                            $fixedAmount = $consultantShare->price !== null
                                ? (float) $consultantShare->price * $nbrDays
                                : null;

                            $consultantAmount = $calcType->calculate(
                                $baseAmount,
                                $fixedAmount,
                                $consultantShare->share_rate !== null ? (float) $consultantShare->share_rate : null
                            );

                            $status = CommissionStatus::PENDING;
                            $globalStatus = CommissionStatus::PENDING;
                        }
                    }

                    $prestation->soins()->attach($item['id'], [
                        'remise' => $item['remise'] ?? 0,
                        'nbr_days' => $nbrDays,
                        'type_salle' => $item['type_salle'],
                        'honoraire' => $item['honoraire'],
                        'pu' => $pu,
                        'consultant_amount' => $consultantAmount,
                        'consultant_amount_status' => $status->value,
                    ]);

                    $totalConsultantAmount += $consultantAmount;
                }

                if ($isEligibleForCommission) {
                    $prestation->update([
                        'consultant_amount' => round($totalConsultantAmount, 2),
                        'consultant_amount_status' => $globalStatus->value,
                    ]);
                }
                break;
            case TypePrestation::CONSULTATIONS->value:
                if ($update) {
                    $prestation->consultations()->detach();
                }

                $hasPriseEnCharge = !empty($prestation->prise_en_charge_id)
                    || (float) ($prestation->amount_pc ?? 0) > 0;
                $hasPayableBy = !empty($prestation->payable_by)
                    || !empty($prestation->convention_id);
                $isEligibleForCommission = !$hasPriseEnCharge && !$hasPayableBy;

                $consultantId = $request->input('consultant_id');
                $isSpecial = (bool) ($prestation->is_special ?? $request->boolean('is_special'));
                $context = CommissionContext::fromSpecial($isSpecial);

                $consultantShare = $isEligibleForCommission
                    ? (ConsultantPrestationShare::where('consultant_id', $consultantId)
                        ->where('prestation_type_id', TypePrestation::CONSULTATIONS->value)
                        ->where('context', $context->value)
                        ->where('is_active', true)
                        ->first()
                        ?? ConsultantPrestationShare::where('consultant_id', $consultantId)
                            ->where('prestation_type_id', TypePrestation::CONSULTATIONS->value)
                            ->where('context', CommissionContext::STANDARD->value)
                            ->where('is_active', true)
                            ->first())
                    : null;

                $calcType = CommissionCalculationType::tryFrom((string) ($consultantShare?->calculation_type ?? ''))
                    ?? CommissionCalculationType::FIXED;

                $totalConsultantAmount = 0.0;
                $globalStatus = CommissionStatus::CANCELLED;

                foreach ($request->post('consultations', []) as $item) {
                    $pu = (float) ($item['pu'] ?? 0);
                    $quantity = max(1, (int) ($item['quantity'] ?? 1));
                    $remise = (float) ($item['remise'] ?? 0);
                    $consultation = Consultation::find($item['id']);

                    $consultantAmount = 0.0;
                    $status = CommissionStatus::CANCELLED;

                    if ($isEligibleForCommission) {
                        $isUsedForCommission = filter_var(
                            data_get($item, 'is_used_for_commission', $consultation?->is_used_for_commission),
                            FILTER_VALIDATE_BOOLEAN
                        );

                        if ($isUsedForCommission && $consultantShare) {
                            $baseAmount = round(($pu * $quantity) * (1 - min($remise, 100) / 100), 2);
                            $fixedAmount = $consultantShare->price !== null
                                ? (float) $consultantShare->price * $quantity
                                : null;

                            $consultantAmount = $calcType->calculate(
                                $baseAmount,
                                $fixedAmount,
                                $consultantShare->share_rate !== null ? (float) $consultantShare->share_rate : null
                            );

                            $status = CommissionStatus::PENDING;
                            $globalStatus = CommissionStatus::PENDING;
                        }
                    }

                    $prestation->consultations()->attach($item['id'], [
                        'date_rdv' => $item['date_rdv'],
                        'remise' => $remise,
                        'quantity' => $quantity,
                        'date_rdv_end' => Carbon::createFromTimeString($item['date_rdv'])->addMinutes((int) $prestationDuration),
                        'pu' => $pu,
                        'consultant_amount' => $consultantAmount,
                        'consultant_amount_status' => $status->value,
                        'day_of_week' => $item['day_of_week'] ?? null,
                    ]);

                    $totalConsultantAmount += $consultantAmount;
                    $this->createRdv($prestation, $consultantId, $request->input('client_id'), $item['date_rdv']);
                }

                if ($isEligibleForCommission) {
                    $prestation->update([
                        'consultant_amount' => round($totalConsultantAmount, 2),
                        'consultant_amount_status' => $globalStatus->value,
                    ]);
                }
                break;

            case TypePrestation::HOSPITALISATION->value:
                if ($update) {
                    $prestation->hospitalisations()->detach();
                }

                $hasPriseEnCharge = !empty($prestation->priseCharge)
                    || !empty($prestation->prise_en_charge_id)
                    || (float) ($prestation->amount_pc ?? 0) > 0;
                $hasPayableBy = !empty($prestation->payable_by)
                    || !empty($prestation->convention_id);
                $isEligibleForCommission = !$hasPriseEnCharge && !$hasPayableBy;

                $consultantId = $request->input('consultant_id');
                $isSpecial = (bool) ($prestation->is_special ?? $request->boolean('is_special'));
                $context = CommissionContext::fromSpecial($isSpecial);

                $consultantShare = $isEligibleForCommission
                    ? (ConsultantPrestationShare::where('consultant_id', $consultantId)
                        ->where('prestation_type_id', TypePrestation::HOSPITALISATION->value)
                        ->where('context', $context->value)
                        ->where('is_active', true)
                        ->first()
                        ?? ConsultantPrestationShare::where('consultant_id', $consultantId)
                            ->where('prestation_type_id', TypePrestation::HOSPITALISATION->value)
                            ->where('context', CommissionContext::STANDARD->value)
                            ->where('is_active', true)
                            ->first())
                    : null;

                $calcType = CommissionCalculationType::tryFrom((string) ($consultantShare?->calculation_type ?? ''))
                    ?? CommissionCalculationType::FIXED;

                $totalConsultantAmount = 0.0;
                $globalStatus = CommissionStatus::CANCELLED;

                foreach ($request->post('hospitalisations', []) as $item) {
                    $pu = (float) ($item['pu'] ?? 0);
                    $quantity = max(1, (int) ($item['quantity'] ?? 1));
                    $remise = (float) ($item['remise'] ?? 0);

                    $consultantAmount = 0.0;
                    $status = CommissionStatus::CANCELLED;

                    if ($isEligibleForCommission && $consultantShare) {
                        $baseAmount = round(($pu * $quantity) * (1 - min($remise, 100) / 100), 2);
                        $fixedAmount = $consultantShare->price !== null
                            ? (float) $consultantShare->price * $quantity
                            : null;

                        $consultantAmount = $calcType->calculate(
                            $baseAmount,
                            $fixedAmount,
                            $consultantShare->share_rate !== null ? (float) $consultantShare->share_rate : null
                        );

                        $status = CommissionStatus::PENDING;
                        $globalStatus = CommissionStatus::PENDING;
                    }

                    $prestation->hospitalisations()->attach($item['id'], [
                        'date_rdv' => $item['date_rdv'],
                        'remise' => $item['remise'] ?? 0,
                        'quantity' => $quantity,
                        'date_rdv_end' => Carbon::createFromTimeString($item['date_rdv'])->addMinutes((int) $prestationDuration),
                        'pu' => $pu,
                        'consultant_amount' => $consultantAmount,
                        'consultant_amount_status' => $status->value,
                    ]);

                    $totalConsultantAmount += $consultantAmount;
                    $this->createRdv($prestation, $consultantId, $request->input('client_id'), $item['date_rdv']);
                }

                if ($isEligibleForCommission) {
                    $prestation->update([
                        'consultant_amount' => round($totalConsultantAmount, 2),
                        'consultant_amount_status' => $globalStatus->value,
                    ]);
                }
                break;
            case TypePrestation::LABORATOIR->value:
                if ($update) {
                    $prestation->examens()->detach();
                }

                $hasPriseEnCharge = !empty($prestation->priseCharge)
                    || !empty($prestation->prise_en_charge_id)
                    || (float) ($prestation->amount_pc ?? 0) > 0;
                $hasPayableBy = !empty($prestation->payable_by)
                    || !empty($prestation->convention_id);
                $isEligibleForCommission = !$hasPriseEnCharge && !$hasPayableBy;

                $consultantId = $request->input('consultant_id');
                $isSpecial = (bool) ($prestation->is_special ?? $request->boolean('is_special'));
                $context = CommissionContext::fromSpecial($isSpecial);

                $consultantShare = $isEligibleForCommission
                    ? (ConsultantPrestationShare::where('consultant_id', $consultantId)
                        ->where('prestation_type_id', TypePrestation::LABORATOIR->value)
                        ->where('context', $context->value)
                        ->where('is_active', true)
                        ->first()
                        ?? ConsultantPrestationShare::where('consultant_id', $consultantId)
                            ->where('prestation_type_id', TypePrestation::LABORATOIR->value)
                            ->where('context', CommissionContext::STANDARD->value)
                            ->where('is_active', true)
                            ->first())
                    : null;

                $calcType = CommissionCalculationType::tryFrom((string) ($consultantShare?->calculation_type ?? ''))
                    ?? CommissionCalculationType::FIXED;

                $totalConsultantAmount = 0.0;
                $globalStatus = CommissionStatus::CANCELLED;

                foreach ($request->input('examens', []) as $item) {
                    $pu = (float) ($item['price'] ?? 0);
                    $b = (float) ($item['b'] ?? 0);
                    $quantity = max(1, (int) ($item['quantity'] ?? 1));
                    $remise = (float) ($item['remise'] ?? 0);

                    if ($prestation->priseCharge && $pu <= 0) {
                        $pu = $b * (float) ($prestation->priseCharge->quotation->taux ?? 0);
                    }

                    $examen = !empty($item['id']) ? Examen::find($item['id']) : null;

                    $consultantAmount = 0.0;
                    $status = CommissionStatus::CANCELLED;

                    if ($isEligibleForCommission) {
                        $isUsedForCommission = filter_var(
                            data_get($item, 'is_used_for_commission', $examen?->is_used_for_commission),
                            FILTER_VALIDATE_BOOLEAN
                        );

                        if ($isUsedForCommission && $consultantShare) {
                            $baseAmount = round(($pu * $quantity) * (1 - min($remise, 100) / 100), 2);
                            $fixedAmount = $consultantShare->price !== null
                                ? (float) $consultantShare->price * $quantity
                                : null;

                            $consultantAmount = $calcType->calculate(
                                $baseAmount,
                                $fixedAmount,
                                $consultantShare->share_rate !== null ? (float) $consultantShare->share_rate : null
                            );

                            $status = CommissionStatus::PENDING;
                            $globalStatus = CommissionStatus::PENDING;
                        }
                    }

                    $prestation->examens()->attach($item['id'], [
                        'remise' => $item['remise'] ?? 0,
                        'quantity' => $quantity,
                        'pu' => $pu,
                        'b' => $b,
                        'consultant_amount' => $consultantAmount,
                        'consultant_amount_status' => $status->value,
                    ]);

                    $totalConsultantAmount += $consultantAmount;
                }

                if ($isEligibleForCommission) {
                    $prestation->update([
                        'consultant_amount' => round($totalConsultantAmount, 2),
                        'consultant_amount_status' => $globalStatus->value,
                    ]);
                }
                break;
            case TypePrestation::PRODUITS->value:
                if ($update) {
                    $prestation->products()->detach();
                }

                foreach ($request->post('products') as $item) {
                    $pu = $item['price'];

                    $prestation->products()->attach($item['id'], [
                        'remise' => $item['remise'],
                        'quantity' => $item['quantity'],
                        'pu' => $pu
                    ]);
                }
                break;
            default:
                throw new Exception("Ce type de prestation n'est pas encore implémenté", Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * @param PrestationRequest $request
     * @param mixed $data
     * @return mixed
     *
     * @permission PrestationController::getDataForPriseEnCharge
     * @permission_desc Récupérer les données pour la prise en charge
     */
    public function getDataForPriseEnCharge(PrestationRequest $request, mixed &$data): mixed
    {
        $amount = 0;
        $amount_pc = 0;
        $amount_remise = 0;
        $requestData = $request->all();

        $priseCharge = null;
        if ($request->input('prise_charge_id')) {
            $priseCharge = PriseEnCharge::find($request->input('prise_charge_id'));

            if ($priseCharge->usage_unique) {
                $priseCharge->update(['used' => true]);
            }
        }

        if (isset($requestData['actes']) && $requestData['actes']) {
            foreach ($request->input('actes') as $acteData) {
                $pu = $acteData['pu'];
                if ($priseCharge) {
                    $amount_acte_pc = ($acteData['quantity'] * $pu * $priseCharge->taux_pc) / 100;
                    $amount_pc += $amount_acte_pc;
                }

                $amount_acte_remise = ($acteData['quantity'] * $pu * $acteData['remise']) / 100;
                $amount_remise += $amount_acte_remise;

                $amount += $acteData['quantity'] * $pu;
            }
        }

        if (isset($requestData['soins']) && $requestData['soins']) {
            foreach ($request->input('soins') as $soinData) {
                $pu = $soinData['pu'];
                if ($priseCharge) {
                    $amount_soin_pc = ($soinData['nbr_days'] * $pu * $priseCharge->taux_pc) / 100;
                    $amount_pc += $amount_soin_pc;
                }

                $amount_soin_remise = ($soinData['nbr_days'] * $pu * $soinData['remise']) / 100;
                $amount_remise += $amount_soin_remise;

                $amount += $soinData['nbr_days'] * $pu;
            }
        }

        if (isset($requestData['consultations']) && $requestData['consultations']) {
            foreach ($request->input('consultations') as $consultationData) {
                $pu = $consultationData['pu'];
                if ($priseCharge) {
                    $amount_consultation_pc = ($consultationData['quantity'] * $pu * $priseCharge->taux_pc) / 100;
                    $amount_pc += $amount_consultation_pc;
                }

                $amount_consultation_remise = ($consultationData['quantity'] * $pu * $consultationData['remise']) / 100;
                $amount_remise += $amount_consultation_remise;

                $amount += $consultationData['quantity'] * $pu;
            }
        }

        if (isset($requestData['hospitalisations']) && $requestData['hospitalisations']) {
            foreach ($request->input('hospitalisations') as $hospitalisationData) {
                $pu = $hospitalisationData['pu'];
                if ($priseCharge) {
                    $amount_examen_pc = ($hospitalisationData['quantity'] * $pu * $priseCharge->taux_pc) / 100;
                    $amount_pc += $amount_examen_pc;
                }

                $amount_examen_remise = ($hospitalisationData['quantity'] * $pu * $hospitalisationData['remise']) / 100;
                $amount_remise += $amount_examen_remise;

                $amount += $hospitalisationData['quantity'] * $pu;
            }
        }

        if (isset($requestData['products']) && $requestData['products']) {
            foreach ($request->input('products') as $productData) {
                $pu = $productData['price'];

                $amount_product_remise = ($productData['quantity'] * $pu * $productData['remise']) / 100;
                $amount_remise += $amount_product_remise;

                $amount += $productData['quantity'] * $pu;
            }
        }

        if (isset($requestData['examens']) && $requestData['examens']) {
            foreach ($request->input('examens') as $examenData) {
                $pu = $examenData['price'];
                if ($priseCharge) {
                    $pu = $examenData['b'] * $priseCharge->quotation->taux;

                    $amount_examen_pc = ($examenData['quantity'] * $pu * $priseCharge->taux_pc) / 100;
                    $amount_pc += $amount_examen_pc;
                }

                $amount_examen_remise = ($examenData['quantity'] * $pu * $examenData['remise']) / 100;
                $amount_remise += $amount_examen_remise;

                $amount += $examenData['quantity'] * $pu;
            }
        }

        if (isset($data['payable_by']) && $data['payable_by']) {
            $data['regulated'] = 1;
        } elseif ($priseCharge) {
            $data['regulated'] = 8;
        } else {
            $data['regulated'] = $amount == ($amount_remise + $amount_pc) ? 8 : 0;
        }

        $data['amount_pc'] = $amount_pc;
        $data['amount_remise'] = $amount_remise;
        $data['amount'] = $amount;

        return $data;
    }

    /**
     * Generates and returns the URL of a PDF invoice for an insurance company.
     *
     * This function validates the request parameters, generates a PDF invoice for the specified
     * insurance company and date range, and returns the URL of the generated PDF. If the PDF
     * already exists, it retrieves the existing file URL instead of generating a new one.
     *
     * @param Request $request The HTTP request object containing the input data.
     *
     * @return \Illuminate\Http\JsonResponse A JSON response containing the URL of the generated or existing PDF invoice.
     *
     * @throws \Throwable If an error occurs during the PDF generation process.
     *
     * @permission PrestationController::printFactureAssurance
     * @permission_desc Imprimer la facture d'assurance
     */
    public function printFactureAssurance(Request $request)
    {
        $request->validate([
            'assurance' => ['required', 'exists:assureurs,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
        ]);

        $assurance = Assureur::find($request->assurance);
        $startDate = Carbon::createFromTimeString($request->input("start_date"));
        $endDate = Carbon::createFromTimeString($request->input("end_date"));
        $fileName = strtoupper('FACTURE-' . $assurance->nom . '-' . $startDate->format('d-m-Y') . '-' . $endDate->format('d-m-Y') . '.pdf');

        $folderPath = 'storage/facture-assurance';
        $filePath   = $folderPath . '/' . $fileName;
        $footer = 'pdfs.reports.factures.footer';

        if (!is_dir($folderPath)) {
            mkdir($folderPath, 0755, true);
        }

        $prestations = Prestation::filterInProgress(
            startDate: $request->input('start_date'),
            endDate: $request->input('end_date'),
            assurance: $request->input('assurance'),
        )->get();

        $centre = Centre::find($request->header('centre'));
        $factureAssurance = FactureAssuranceByCentre::where('centre_id', $centre->id)->first();
        $numero = FactureAssociate::max('id') ? FactureAssociate::max('id') + 1 : 1;
        $numeroPad = Str::padLeft((string) $numero, 4, '0');
        $month = now()->format('m');
        $year = now()->format('Y');
        $code = 'N°' . $numeroPad . $month . '/' . Str::upper($centre->reference) . '/' . $year;
        $media = $centre->medias()->where('name', 'logo')->first();

        $data = [
            'assurance' => $assurance,
            'prestations' => $prestations,
            'code' => $code,
            'centre' => $centre,
            'logo' => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'factureAssurance' => $factureAssurance
        ];

        try {
            save_browser_shot_pdf(
                view: 'pdfs.factures.assurances.facture-assurance',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                footer: $footer,
                margins: [15, 10, 15, 10]
            );
        } catch (CouldNotTakeBrowsershot | Throwable $e) {
            Log::error($e->getMessage());
            return response()->json([
                'message' => __("Une erreur inattendue est survenue lors de la génération du PDF.")
            ], 400);
        }

        $totalAmount = $prestations->sum(function ($prest) {
            return $prest->factures()->where('type', 2)->sum('amount_pc') / 100;
        });

        $facture = $assurance->factures()->create([
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'code' => $code,
            'amount' => $totalAmount,
            'date' => now(),
        ]);

        $facture->medias()->create([
            'name' => "FACTURE-ASSOCIATE",
            'disk' => 'public',
            'path' => 'facture-assurance/' . $fileName,
            'filename' => $fileName,
            'mimetype' => 'pdf',
            'extension' => 'pdf',
        ]);

        $pdfContent = file_get_contents($filePath);
        $base64 = base64_encode($pdfContent);

        return response()->json([
            'base64' => $base64,
            'filename' => $fileName
        ]);
    }

    /**
     * Generates and returns the URL of a PDF invoice for an insurance company.
     *
     * This function validates the request parameters, generates a PDF invoice for the specified
     * insurance company and date range, and returns the URL of the generated PDF. If the PDF
     * already exists, it retrieves the existing file URL instead of generating a new one.
     *
     * @param Request $request The HTTP request object containing the input data.
     *
     * @return \Illuminate\Http\JsonResponse A JSON response containing the URL of the generated or existing PDF invoice.
     *
     * @throws \Throwable If an error occurs during the PDF generation process.
     *
     * @permission PrestationController::updateStatusExamen
     * @permission_desc Remettre un résultat d'examen en précisant le canal de remise
     */
    public function updateStatusExamen(Request $request)
    {
        $request->validate([
            'prestation_ids' => ['required', 'array'],
            'prestation_ids.*' => ['required', 'exists:prestations,id'],
            'delivery_channel_id' => ['required', 'exists:delivery_channels,id'],
        ]);

        $newStatus = StateExamen::REMIS->value;
        $deliveryChannelId = $request->input('delivery_channel_id');
        $userId = auth()->id();

        $resultsDebug = [];

        foreach ($request->input('prestation_ids') as $prestationId) {
            $prestation = Prestation::with([
                'createdBy:id,nom_utilisateur',
                'updatedBy:id,nom_utilisateur',
                'payableBy',
                'client',
                'client.sexe',
                'client.societe',
                'consultant',
                'priseCharge',
                'priseCharge.assureur',
                'priseCharge.quotation',
                'actes',
                'soins',
                'consultations',
                'hospitalisations',
                'products',
                'examens',
                'examens.kbPrelevement',
                'examens.typePrelevement',
                'examens.paillasse',
                'examens.subFamilyExam',
                'examens.subFamilyExam.familyExam',
                'examens.elementPaillasses',
                'examens.elementPaillasses.group_populations',
                'examens.elementPaillasses.typeResult',
                'examens.elementPaillasses.catPredefinedList',
                'examens.elementPaillasses.parent',
                'examens.elementPaillasses.children',
                'centre',
                'factures',
                'factures.regulations',
                'factures.regulations.regulationMethod',
                'results',
                'results.elementPaillasse',
                'results.elementPaillasse.examen',
                'results.elementPaillasse.group_populations',
                'results.groupePopulation',
            ])->find($prestationId);

            if (!$prestation) {
                continue;
            }

            $exists = DB::table('prestationables')
                ->where('prestation_id', $prestation->id)
                ->where(function ($query) {
                    $query->where('status_examen', StateExamen::VALIDATED->value)
                        ->orWhere('status_examen', StateExamen::PRINTED->value)
                        ->orWhere('status_examen', StateExamen::REMIS->value);
                })
                ->exists();

            if (!$exists) {
                continue;
            }

            DB::beginTransaction();
            try {
                DB::table('prestationables')
                    ->where('prestation_id', $prestation->id)
                    ->where(function ($query) {
                        $query->where('status_examen', StateExamen::VALIDATED->value)
                            ->orWhere('status_examen', StateExamen::PRINTED->value)
                            ->orWhere('status_examen', StateExamen::REMIS->value);
                    })
                    ->update([
                        'status_examen' => $newStatus,
                    ]);

                $prestation->update([
                    'is_result_emitted' => true
                ]);

                $archive = PatientResultArchive::where('prestation_id', $prestation->id)->first();
                $archiveData = [
                    'delivery_channel_id' => $deliveryChannelId,
                    'updated_by'          => $userId,
                ];

                $printCount = 1;
                if ($archive) {
                    $archive->increment('count');
                    $archive->update($archiveData);
                    $printCount = $archive->fresh()->count;
                } else {
                    PatientResultArchive::create(array_merge([
                        'prestation_id' => $prestation->id,
                        'count'         => 1,
                        'created_by'    => $userId,
                    ], $archiveData));
                    $printCount = 1;
                }

                $isDuplicata = ($printCount > 10);

                $results = $prestation->results;
                $facture = $prestation->factures()->where('type', 2)->first();

                $anteriorityResult = [];
                $prestations = Prestation::where('client_id', $prestation->client_id)->get();
                foreach ($prestations as $prest) {
                    foreach ($prest->examens as $examen) {
                        foreach ($examen->elementPaillasses as $elementPaillasse) {
                            $result = Result::query()->with([
                                'elementPaillasse',
                                'elementPaillasse.typeResult'
                            ])
                                ->where('element_paillasse_id', $elementPaillasse->id)
                                ->whereNotIn('prestation_id', [$prestation->id])
                                ->whereHas('prestation', function ($query) use ($prestation) {
                                    $query->where('client_id', $prestation->client_id)
                                        ->where('created_at', '<', $prestation->created_at);
                                })
                                ->latest()
                                ->first();

                            if ($result) {
                                $anteriorityResult[] = [
                                    'prestation_id' => $result->prestation_id,
                                    'element_paillasse_id' => $elementPaillasse->id,
                                    'result' => $result,
                                ];
                            }
                        }
                    }
                }

                $centre = $prestation->centre;
                $media = $centre ? $centre->medias()->where('name', 'logo')->first() : null;

                $folderPath = "storage/results";
                if (!file_exists(public_path($folderPath))) {
                    mkdir(public_path($folderPath), 0755, true);
                }

                $fileName = "RESULT_" . ($centre ? $centre->reference : 'LAB') . '_' . now()->format("d_m_Y_H_i_s") . '_' . $prestation->client->ref_cli . '_' . $prestation->id . '.pdf';
                $relativePath = "$folderPath/$fileName";
                $absolutePdfPath = public_path($relativePath);
                $footer = 'pdfs.results.footer';

                $data = [
                    'print_date' => now()->format('d/m/Y'),
                    'date_saisie' => $results->isNotEmpty() && $results->first()->created_at ? $results->first()->created_at->format('d/m/Y') : now()->format('d/m/Y'),
                    'prestation' => $prestation,
                    'results' => $results,
                    'facture' => $facture,
                    'preleve_date' => !empty($prestation->last_prelevement['preleve_date']) ? Carbon::parse($prestation->last_prelevement['preleve_date'])->format('d/m/Y') : now()->format('d/m/Y'),
                    'logo' => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                    'centre' => $centre,
                    'anteriorities' => $anteriorityResult,
                    'filename' => $fileName,
                    'is_duplicata' => $isDuplicata,
                    'print_count' => $printCount
                ];

                // Génération du PDF via Browsershot
                save_browser_shot_pdf(
                    view: 'pdfs.results.body',
                    data: $data,
                    folderPath: $folderPath,
                    path: $relativePath,
                    footer: $footer,
                    margins: [5, 8, 10, 8]
                );

                DB::commit();

                // Chiffrement et Envoi
                $client = $prestation->client;
                if ($client && !empty($client->email) && file_exists($absolutePdfPath)) {
                    $codePin = (string) rand(1000, 9999);
                    $token = Str::random(64);

                    PatientAccessCode::updateOrCreate(
                        ['prestation_id' => $prestation->id],
                        [
                            'client_id'  => $client->id,
                            'code'       => $codePin,
                            'token'      => $token,
                            'expires_at' => Carbon::now()->addHours(48),
                            'is_used'    => false,
                            'created_by' => $userId,
                            'updated_by' => $userId,
                        ]
                    );

                    $encryptedFileName = "SECURED_" . $fileName;
                    $encryptedRelativePath = "$folderPath/$encryptedFileName";
                    $absoluteEncryptedPath = public_path($encryptedRelativePath);

                    // Chiffrement via qpdf.exe situé dans public/
                    $qpdfPath = public_path('qpdf.exe');
                    $command = "\"{$qpdfPath}\" --encrypt {$codePin} {$codePin} 256 -- \"{$absolutePdfPath}\" \"{$absoluteEncryptedPath}\"";

                    exec($command, $output, $returnVar);

                    $pdfToSend = ($returnVar === 0 && file_exists($absoluteEncryptedPath)) ? $absoluteEncryptedPath : $absolutePdfPath;

                    try {
                        Mail::to($client->email)->send(new PatientResultSecuredMail($client, $codePin, $pdfToSend));
                        Log::info("PDF chiffré envoyé avec succès à : {$client->email} (Code PIN: {$codePin}) [Duplicata: " . ($isDuplicata ? 'OUI' : 'NON') . "]");
                    } catch (\Exception $e) {
                        Log::error("Erreur d'envoi de l'e-mail sécurisé : " . $e->getMessage());
                    }

                    $resultsDebug[] = [
                        'prestation_id' => $prestation->id,
                        'client_email' => $client->email,
                        'code_pin' => $codePin,
                        'print_count' => $printCount,
                        'is_duplicata' => $isDuplicata
                    ];
                }

            } catch (CouldNotTakeBrowsershot | Throwable $e) {
                DB::rollBack();
                Log::error("Erreur génération PDF / Envoi : " . $e->getMessage());

                return response()->json([
                    'message' => __("Une erreur inattendue est survenue lors de la génération du document.")
                ], 400);
            }
        }

        return response()->json([
            'message' => __("L'état des examens a bien été mis à jour, le PDF a été chiffré et envoyé au patient par e-mail."),
            'debug' => $resultsDebug
        ]);
    }

    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::statusExamen
     * @permission_desc Changer l’état des examens pour les prestations spécifiées.
     * @throws Throwable
     */
    public function statusExamen(Request $request)
    {
        $request->validate([
            'prestation_ids' => ['required', 'array'],
            'prestation_ids.*' => ['required', 'integer', 'exists:prestations,id'],
            'status' => ['required', new Enum(StateExamen::class)],
        ]);

        $status = $request->input('status');
        $userId = auth()->id();

        $prestationables = Prestationable::whereIn('prestation_id', $request->prestation_ids)
            ->where('status_examen', StateExamen::VALIDATED->value)
            ->get();

        $prestationables->each(function ($prestationable) use ($status) {
            $updateData = [
                'status_examen' => $status,
                'printed_at' => now(),
                'printed_by' => auth()->id(),
            ];
            $prestationable->update($updateData);
        });

        Prestation::whereIn('id', $request->prestation_ids)->update([
            'printed_at' => now(),
            'printed_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $path = null;

        if (in_array($request->input('status'), ['printed', 'remis'])) {
            DB::beginTransaction();
            try {
                $prestation = Prestation::with([
                    'createdBy:id,nom_utilisateur',
                    'updatedBy:id,nom_utilisateur',
                    'payableBy',
                    'client',
                    'client.sexe',
                    'client.societe',
                    'consultant',
                    'consultant',
                    'priseCharge',
                    'priseCharge.assureur',
                    'priseCharge.quotation',
                    'actes',
                    'soins',
                    'consultations',
                    'hospitalisations',
                    'products',
                    'examens',
                    'examens.kbPrelevement',
                    'examens.typePrelevement',
                    'examens.paillasse',
                    'examens.subFamilyExam',
                    'examens.subFamilyExam.familyExam',
                    'examens.elementPaillasses',
                    'examens.elementPaillasses.group_populations',
                    'examens.elementPaillasses.typeResult',
                    'examens.elementPaillasses.catPredefinedList',
                    'examens.elementPaillasses.parent',
                    'examens.elementPaillasses.children',
                    'centre',
                    'factures',
                    'factures.regulations',
                    'factures.regulations.regulationMethod',
                    'results',
                    'results.elementPaillasse',
                    'results.elementPaillasse.examen',
                    'results.elementPaillasse.group_populations',
                    'results.groupePopulation',
                ])
                    ->where('id', $request->prestation_ids[0])
                    ->first();
                if (!$prestation) {
                    DB::rollBack();
                    return response()->json(['message' => __("Prestation introuvable.")], 404);
                }
                $archive = PatientResultArchive::where('prestation_id', $prestation->id)->first();
                $archiveData = [
                    'updated_by' => $userId,
                ];
                $printCount = 1;
                if ($archive) {
                    $archive->increment('count');
                    $archive->update($archiveData);
                    $printCount = $archive->fresh()->count;
                } else {
                    PatientResultArchive::create([
                        'prestation_id' => $prestation->id,
                        'count'         => 1,
                        'created_by'    => $userId,
                        'updated_by'    => $userId,
                    ]);
                    $printCount = 1;
                }

                $isDuplicata = ($printCount > 2);

                $results = $prestation->results;
                $facture = $prestation->factures()->where('type', 2)->first();

                $anteriorityResult = [];
                $prestations = Prestation::where('client_id', $prestation->client_id)->get();
                foreach ($prestations as $prest) {
                    foreach ($prest->examens as $examen) {
                        foreach ($examen->elementPaillasses as $elementPaillasse) {
                            $result = Result::query()->with([
                                'elementPaillasse',
                                'elementPaillasse.typeResult'
                            ])
                                ->where('element_paillasse_id', $elementPaillasse->id)
                                ->whereNotIn('prestation_id', [$prestation->id])
                                ->whereHas('prestation', function ($query) use ($prestation) {
                                    $query->where('client_id', $prestation->client_id)
                                        ->where('created_at', '<', $prestation->created_at);
                                })
                                ->latest()
                                ->first();


                            if ($result) {
                                $anteriorityResult[] = [
                                    'prestation_id' => $result->prestation_id,
                                    'element_paillasse_id' => $elementPaillasse->id,
                                    'result' => $result,
                                ];
                            }
                        }
                    }
                }

                $centre = $prestation->centre;
                $media = $centre->medias()->where('name', 'logo')->first();

                $folderPath = "storage/results";
                $fileName = "RESULT_" . $centre->reference . '_' . now()->format("d_m_Y_H_i_s") . '_' . $prestation->client->ref_cli . '_' . $prestation->id . '.pdf';
                $path = "$folderPath/$fileName";
                $footer = 'pdfs.results.footer';

                $data = [
                    'print_date' => now()->format('d/m/Y'),
                    'date_saisie' => $results->first()->created_at->format('d/m/Y'),
                    'prestation' => $prestation,
                    'results' => $results,
                    'facture' => $facture,
                    'preleve_date' => Carbon::parse($prestation->last_prelevement['preleve_date'])->format('d/m/Y'),
                    'logo' => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                    'centre' => $centre,
                    'anteriorities' => $anteriorityResult,
                    'filename' => $fileName,
                    'is_duplicata' => $isDuplicata,
                    'print_count' => $printCount
                ];
                save_browser_shot_pdf(
                    view: 'pdfs.results.body',
                    data: $data,
                    folderPath: $folderPath,
                    path: $path,
                    footer: $footer,
                    margins: [5, 8, 10, 8]
                );
            } catch (CouldNotTakeBrowsershot | Throwable $e) {
                DB::rollBack();
                Log::error($e->getMessage());

                return \response()->json([
                    'message' => __("Un erreur inattendue est survenu.")
                ], 400);
            }
            DB::commit();
        }

        return response()->json([
            'message' => __("L'état des examens a bien été mis à jour."),
            'url' => $path ? config('app.url') . '/' . $path : null
        ]);
    }

    private function createRdv(Prestation $prestation, $consultantId, $clientId, $date)
    {
        $isActe = $prestation->type === TypePrestation::ACTES;
        $isConsultation = $prestation->type === TypePrestation::CONSULTATIONS;
        $userId = auth()->id();

        $prestation->appointments()->updateOrCreate(
            [
                'client_id' => $prestation->client_id,
                'consultant_id' => $prestation->consultant_id,
                'dateheure_rdv' => $date,
            ],
            [
                'type'                 => RendezVousType::BILLED->value,
                'details'              => "Rendez-vous programmé pour le client " . $prestation->client->nomcomplet_client . " et le consultant " . $prestation->consultant->nomcomplet,
                'nombre_jour_validite' => AppointmentDuration::DEFAULT->value,
                'duration'             => AppointmentDuration::DEFAULT->value,
                'is_acte'              => $isActe,
                'is_consultation'      => $isConsultation,
                'created_by'           => $userId,
                'updated_by'           => $userId,
            ]
        );

        //        Todo: Mettre en marche les notifications envoyées
        //        Todo: $consultant = Consultant::find($consultantId);
        //        Todo: $consultant->user()->notify(SendRdvNotification::class);
    }
    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::print_deleted_prestations
     * @permission_desc Imprimer l'état des prestations supprimées
     * @throws Throwable
     */
    public function print_deleted_prestations(Request $request)
    {
        try {
            $centreId = $request->header('centre');

            if (!$centreId) {
                return response()->json([
                    'message' => 'Centre non fourni'
                ], 400);
            }

            $dateFin = Carbon::now()->endOfDay();
            $dateDebutActive = Carbon::now()->subMonth()->startOfDay();

            $relations = ['client', 'consultant', 'payableBy', 'createdBy', 'updatedBy'];

            $result = Prestation::onlyTrashed()
                ->with($relations)
                ->where('centre_id', $centreId)
                ->whereBetween('deleted_at', [$dateDebutActive, $dateFin])
                ->orderBy('created_at', 'ASC')
                ->get();

            if ($result->isEmpty()) {
                return response()->json([
                    'message' => 'Aucune donnée trouvée pour le mois dernier.'
                ], 404);
            }

            $centre = Centre::find($centreId);
            $media = $centre?->medias()->where('name', 'logo')->first();

            $data = [
                'result' => $result,
                'logo'   => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre' => $centre,
                'start'  => $dateDebutActive->toDateTimeString(),
                'end'    => $dateFin->toDateTimeString()
            ];

            $fileName = strtoupper('prestations_deleted_' . now()->format('YmdHis')) . '.pdf';
            $folderPath = 'storage/prestations_deleted';
            $filePath = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            save_browser_shot_pdf(
                view: 'pdfs.prestations_deleted.prestations_deleted',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [15, 10, 15, 10],
                footer: 'pdfs.reports.factures.footer',
                format: 'A4',
                direction: 'landscape'
            );

            if (!file_exists($filePath)) {
                return response()->json([
                    'message' => 'Le fichier PDF n\'a pas été généré.'
                ], 500);
            }

            // Encodage en Base64
            $pdfContent = file_get_contents($filePath);
            $base64 = base64_encode($pdfContent);

            return response()->json([
                'result'   => $result,
                'base64'   => $base64,
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (ValidationException $e) {
            return response()->json([
                'error'    => 'Erreur de validation',
                'messages' => $e->errors()
            ], 422);

        } catch (Exception $e) {
            return response()->json([
                'error'   => 'Une erreur est survenue',
                'message' => $e->getMessage()
            ], 500);
        }
    }


    public function get_all_prestations_deleted(Request $request)
    {
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Centre non fourni'
            ], 400);
        }

        $query = Prestation::onlyTrashed()
            ->where('centre_id', $centreId);

        if ($request->filled('date')) {
            $query->whereDate('deleted_at', $request->input('date'));
        } else {
            $query->whereYear('deleted_at', now()->year)
                ->whereMonth('deleted_at', now()->month);
        }

        $totalPrestations = $query->count();

        return response()->json([
            'message' => 'Nombre total de prestations supprimées récupéré avec succès',
            'total' => $totalPrestations
        ], 200);
    }

    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::get_count_prestations_by_regulated
     * @permission_desc Etats des prestations par statut(En cours, facture crée etc....)
     * @throws Throwable
     */
    public function get_count_prestations_by_regulated(Request $request)
    {
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Centre non fourni'
            ], 400);
        }

        $timezone = config('app.timezone');

        $startDateInput = $request->input('start_date');
        $endDateInput = $request->input('end_date');
        $dateInput = $request->input('date');

        if ($startDateInput && $endDateInput) {
            $startDate = \Carbon\Carbon::parse($startDateInput, $timezone)->startOfDay();
            $endDate = \Carbon\Carbon::parse($endDateInput, $timezone)->endOfDay();
        } elseif ($dateInput) {
            $startDate = \Carbon\Carbon::parse($dateInput, $timezone)->startOfDay();
            $endDate = \Carbon\Carbon::parse($dateInput, $timezone)->endOfDay();
        } else {
            $startDate = \Carbon\Carbon::yesterday($timezone)->startOfDay();
            $endDate = \Carbon\Carbon::yesterday($timezone)->endOfDay();
        }

        $query = Prestation::where('centre_id', $centreId)
            ->whereBetween('created_at', [$startDate, $endDate]);

        $counts = $query->select('regulated', \DB::raw('count(*) as total'))
            ->groupBy('regulated')
            ->pluck('total', 'regulated');

        return response()->json([
            'message' => 'Nombre de prestations par statut récupéré avec succès',
            'periode' => [
                'start_date' => $startDate->toDateTimeString(),
                'end_date'   => $endDate->toDateTimeString(),
            ],
            'data' => [
                'creer'        => $counts[0] ?? $counts['0'] ?? 0,
                'en_cours'     => $counts[1] ?? $counts['1'] ?? 0,
                'reglee'       => $counts[2] ?? $counts['2'] ?? 0,
                'annulee'      => $counts[3] ?? $counts['3'] ?? 0,
                'facture_cree' => $counts[5] ?? $counts['5'] ?? 0,
            ]
        ], 200);
    }
    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::get_facture_paid_by_day
     * @permission_desc Imprimer l'état des factures par jour / compétences
     * @throws Throwable
     */
    public function get_facture_paid_by_day(Request $request)
    {
        DB::beginTransaction();

        try {
            $prestations = Prestation::with([
                'factures.regulations',
                'client',
                'consultant',
                'prestationables',
                'centre',
                'priseCharge',
                'payableBy'
            ])
                ->where('centre_id', $request->header('centre'));


            $titreParts = [];

            if ($request->filled('status')) {
                if ($request->status === 'regle') {
                    $prestations->where('regulated', 2);
                    $titreParts[] = "Facturés réglés";
                } elseif ($request->status === 'non_regle') {
                    $prestations->whereIn('regulated', [0, 1, 5,9,8]);
                    $titreParts[] = "Facturés non réglés";
                }
            } elseif (!$request->filled('date_reglement_start')) {
                $titreParts[] = "Réglés et Non réglés";
            }

            if ($request->filled('payment_type')) {
                $paymentType = $request->payment_type;
                if ($paymentType === 'prise_en_charge') {
                    $prestations->whereHas('priseCharge');
                    $titreParts[] = "Prise en charge";
                } elseif ($paymentType === 'client_tiers') {
                    $prestations->whereHas('payableBy');
                    $titreParts[] = "Client tiers";
                } elseif ($paymentType === 'comptant') {
                    $prestations->whereDoesntHave('priseCharge')
                        ->whereNull('payable_by');
                    $titreParts[] = "Comptant";
                }
            }

            if ($request->filled('facture_start') && $request->filled('facture_end')) {
                $startFacture = Carbon::parse($request->facture_start)->startOfDay();
                $endFacture   = Carbon::parse($request->facture_end)->endOfDay();

                $prestations->whereHas('factures', function ($q) use ($startFacture, $endFacture) {
                    $q->whereBetween('created_at', [$startFacture, $endFacture]);
                });

                $titreParts[] = "Factures du {$startFacture->format('d/m/Y')} au {$endFacture->format('d/m/Y')}";
            }

            if ($request->filled('prestation_start') && $request->filled('prestation_end')) {
                $startPresta = Carbon::parse($request->prestation_start)->startOfDay();
                $endPresta   = Carbon::parse($request->prestation_end)->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$startPresta, $endPresta]);
                $titreParts[] = "Prestations du {$startPresta->format('d/m/Y')} au {$endPresta->format('d/m/Y')}";
            }

            if ($request->filled('date_reglement_start') && $request->filled('date_reglement_end')) {
                $startReg = Carbon::parse($request->date_reglement_start)->startOfDay();
                $endReg   = Carbon::parse($request->date_reglement_end)->endOfDay();
                $factureIds = \App\Models\Regulation::whereBetween('date', [$startReg, $endReg])
                    ->pluck('facture_id');
                $prestations->whereHas('factures', function ($q) use ($factureIds) {
                    $q->whereIn('id', $factureIds);
                });

                $titreParts[] = "Règlements du {$startReg->format('d/m/Y')} au {$endReg->format('d/m/Y')}";
            }

            if (!$request->filled('facture_start') && !$request->filled('prestation_start') && !$request->filled('date_reglement_start')) {
                $todayStart = Carbon::today()->startOfDay();
                $todayEnd   = Carbon::today()->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$todayStart, $todayEnd]);
                $titreParts[] = "Prestations du jour ({$todayStart->format('d/m/Y')})";
            }

            $prestations = $prestations->orderBy('created_at', 'ASC')->get();

            if ($prestations->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $centre = Centre::find($request->header('centre'));
            $media  = $centre->medias()->where('name', 'logo')->first();
            $titre  = implode(" - ", $titreParts);

            $data = [
                'prestations' => $prestations,
                'logo'        => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'      => $centre,
                'titre'       => $titre,
                'request'     => $request,
            ];

            $fileName   = strtoupper('prestations-clients-' . now()->format('YmdHis') . '.pdf');
            $folderPath = 'storage/prestations-clients';
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }
            $footer = 'pdfs.reports.factures.footer';

            save_browser_shot_pdf(
                view: 'pdfs.prestations-clients-regles.prestations-clients-regles',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 10, 15, 10],
                footer: $footer
            );

            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['message' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64     = base64_encode($pdfContent);

            return response()->json([
                'prestations' => $prestations,
                'base64'      => $base64,
                'url'         => $filePath,
                'filename'    => $fileName,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Une erreur est survenue lors de la génération du rapport.',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::get_facture_by_users
     * @permission_desc Imprimer l'état des factures par caissier(è)
     * @throws Throwable
     */
    public function get_facture_by_users(Request $request)
    {
        DB::beginTransaction();

        try {
            $user = $request->user();

            if (!$user) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Utilisateur non authentifié.'
                ], 401);
            }

            $prestations = Prestation::with([
                'factures.regulations',
                'client',
                'consultant',
                'prestationables',
                'centre',
                'priseCharge',
                'payableBy'
            ])
                ->where('centre_id', $request->header('centre'))
                ->whereHas('factures', function ($q) use ($user) {
                    $q->where('created_by', $user->id);
                });

            $titreParts = ["Utilisateur : {$user?->nom_utilisateur}"];

            if ($request->filled('status')) {
                if ($request->status === 'regle') {
                    $prestations->where('regulated', 2);
                    $titreParts[] = "Facturés réglés";
                } elseif ($request->status === 'non_regle') {
                    $prestations->whereIn('regulated', [0, 1, 5,9,8]);
                    $titreParts[] = "Facturés non réglés";
                }
            } elseif (!$request->filled('date_reglement_start')) {
                $titreParts[] = "Réglés et Non réglés";
            }

            if ($request->filled('payment_type')) {
                $paymentType = $request->payment_type;
                if ($paymentType === 'prise_en_charge') {
                    $prestations->whereHas('priseCharge');
                    $titreParts[] = "Prise en charge";
                } elseif ($paymentType === 'client_tiers') {
                    $prestations->whereHas('payableBy');
                    $titreParts[] = "Client tiers";
                } elseif ($paymentType === 'comptant') {
                    $prestations->whereDoesntHave('priseCharge')
                        ->whereNull('payable_by');
                    $titreParts[] = "Comptant";
                }
            }

            if ($request->filled('facture_start') && $request->filled('facture_end')) {
                $startFacture = Carbon::parse($request->facture_start)->startOfDay();
                $endFacture   = Carbon::parse($request->facture_end)->endOfDay();

                $prestations->whereHas('factures', function ($q) use ($startFacture, $endFacture, $user) {
                    $q->where('created_by', $user->id)
                        ->whereBetween('created_at', [$startFacture, $endFacture]);
                });

                $titreParts[] = "Factures du {$startFacture->format('d/m/Y')} au {$endFacture->format('d/m/Y')}";
            }

            if ($request->filled('prestation_start') && $request->filled('prestation_end')) {
                $startPresta = Carbon::parse($request->prestation_start)->startOfDay();
                $endPresta   = Carbon::parse($request->prestation_end)->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$startPresta, $endPresta]);
                $titreParts[] = "Prestations du {$startPresta->format('d/m/Y')} au {$endPresta->format('d/m/Y')}";
            }

            if ($request->filled('date_reglement_start') && $request->filled('date_reglement_end')) {
                $startReg = Carbon::parse($request->date_reglement_start)->startOfDay();
                $endReg   = Carbon::parse($request->date_reglement_end)->endOfDay();
                $factureIds = \App\Models\Regulation::whereBetween('date', [$startReg, $endReg])
                    ->pluck('facture_id');
                $prestations->whereHas('factures', function ($q) use ($factureIds, $user) {
                    $q->where('created_by', $user->id)
                        ->whereIn('id', $factureIds);
                });

                $titreParts[] = "Règlements du {$startReg->format('d/m/Y')} au {$endReg->format('d/m/Y')}";
            }

            if (!$request->filled('facture_start') && !$request->filled('prestation_start') && !$request->filled('date_reglement_start')) {
                $todayStart = Carbon::today()->startOfDay();
                $todayEnd   = Carbon::today()->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$todayStart, $todayEnd]);
                $titreParts[] = "Prestations du jour ({$todayStart->format('d/m/Y')})";
            }

            $prestations = $prestations->orderBy('created_at', 'ASC')->get();

            if ($prestations->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $centre = Centre::find($request->header('centre'));
            $media  = $centre?->medias()->where('name', 'logo')->first();
            $titre  = implode(" - ", $titreParts);

            $data = [
                'prestations' => $prestations,
                'logo'        => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'      => $centre,
                'titre'       => $titre,
                'user'        => $user,
                'request'     => $request,
            ];

            $fileName   = strtoupper('prestations-utilisateur-' . $user->id . '-' . now()->format('YmdHis') . '.pdf');
            $folderPath = 'storage/prestations-clients';
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }
            $footer = 'pdfs.reports.factures.footer';

            save_browser_shot_pdf(
                view: 'pdfs.prestations-clients-regles-users.prestations-clients-regles-users',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: $footer
            );

            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['message' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64     = base64_encode($pdfContent);

            return response()->json([
                'prestations' => $prestations,
                'user'        => $user,
                'base64'      => $base64,
                'url'         => $filePath,
                'filename'    => $fileName,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Une erreur est survenue lors de la génération du rapport.',
                'error'   => $e->getMessage()
            ], 500);
        }
    }


    /**
     * Generate and return a PDF report of invoices and prestations for a specific patient.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::get_facture_by_patient
     * @permission_desc Imprimer l'état des factures et prestations d'un patient
     * @throws Throwable
     */
    public function get_facture_by_patient(Request $request)
    {
        $request->validate([
            'client_id' => 'required|integer|exists:clients,id',
            'prise_charge_id' => 'nullable|integer',
            'payable_by' => 'nullable|integer|exists:clients,id',
        ]);

        DB::beginTransaction();

        try {
            $user = $request->user();

            if (!$user) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Utilisateur non authentifié.'
                ], 401);
            }

            $client = Client::findOrFail($request->client_id);

            $prestations = Prestation::with([
                'factures.regulations',
                'client',
                'consultant',
                'prestationables',
                'centre',
                'priseCharge',
                'payableBy'
            ])
                ->where('centre_id', $request->header('centre'))
                ->where('client_id', $client->id);

            $titreParts = ["Patient : {$client->nomcomplet_client}"];

            if ($request->filled('status')) {
                if ($request->status === 'regle') {
                    $prestations->whereIn('regulated', [2,9]);
                    $titreParts[] = "Facturés réglés";
                } elseif ($request->status === 'non_regle') {
                    $prestations->whereIn('regulated', [0, 1, 5, 9,8]);
                    $titreParts[] = "Facturés non réglés";
                }
            } elseif (!$request->filled('date_reglement_start')) {
                $titreParts[] = "Réglés et Non réglés";
            }

            if ($request->filled('payment_type')) {
                $paymentType = $request->payment_type;

                if ($paymentType === 'prise_en_charge') {
                    $prestations->whereHas('priseCharge', function ($q) use ($request) {
                        if ($request->filled('prise_charge_id')) {
                            $q->where('assureur_id', $request->prise_charge_id);
                        }
                    });
                    $titreParts[] = "Prise en charge";
                } elseif ($paymentType === 'client_tiers') {
                    $prestations->whereHas('payableBy');
                    if ($request->filled('payable_by')) {
                        $prestations->where('payable_by', $request->payable_by);
                    }
                    $titreParts[] = "Client tiers";
                } elseif ($paymentType === 'comptant') {
                    $prestations->whereDoesntHave('priseCharge')
                        ->whereNull('payable_by');
                    $titreParts[] = "Comptant";
                }
            } else {
                if ($request->filled('prise_charge_id')) {
                    $prestations->whereHas('priseCharge', function ($q) use ($request) {
                        $q->where('assureur_id', $request->prise_charge_id);
                    });
                }
                if ($request->filled('payable_by')) {
                    $prestations->where('payable_by', $request->payable_by);
                }
            }

            if ($request->filled('facture_start') && $request->filled('facture_end')) {
                $startFacture = Carbon::parse($request->facture_start)->startOfDay();
                $endFacture   = Carbon::parse($request->facture_end)->endOfDay();

                $prestations->whereHas('factures', function ($q) use ($startFacture, $endFacture) {
                    $q->whereBetween('created_at', [$startFacture, $endFacture]);
                });

                $titreParts[] = "Factures du {$startFacture->format('d/m/Y')} au {$endFacture->format('d/m/Y')}";
            }

            if ($request->filled('prestation_start') && $request->filled('prestation_end')) {
                $startPresta = Carbon::parse($request->prestation_start)->startOfDay();
                $endPresta   = Carbon::parse($request->prestation_end)->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$startPresta, $endPresta]);
                $titreParts[] = "Prestations du {$startPresta->format('d/m/Y')} au {$endPresta->format('d/m/Y')}";
            }

            if ($request->filled('date_reglement_start') && $request->filled('date_reglement_end')) {
                $startReg = Carbon::parse($request->date_reglement_start)->startOfDay();
                $endReg   = Carbon::parse($request->date_reglement_end)->endOfDay();
                $factureIds = \App\Models\Regulation::whereBetween('date', [$startReg, $endReg])
                    ->pluck('facture_id');

                $prestations->whereHas('factures', function ($q) use ($factureIds) {
                    $q->whereIn('id', $factureIds);
                });

                $titreParts[] = "Règlements du {$startReg->format('d/m/Y')} au {$endReg->format('d/m/Y')}";
            }

            if (
                !$request->filled('facture_start')
                && !$request->filled('prestation_start')
                && !$request->filled('date_reglement_start')
            ) {
                $todayStart = Carbon::today()->startOfDay();
                $todayEnd   = Carbon::today()->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$todayStart, $todayEnd]);
                $titreParts[] = "Prestations du jour ({$todayStart->format('d/m/Y')})";
            }

            $prestations = $prestations->orderBy('created_at', 'ASC')->get();

            if ($prestations->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $centre = Centre::find($request->header('centre'));
            $media  = $centre?->medias()->where('name', 'logo')->first();
            $titre  = implode(" - ", $titreParts);

            $data = [
                'prestations' => $prestations,
                'logo'        => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'      => $centre,
                'titre'       => $titre,
                'client'      => $client,
                'user'        => $user,
                'request'     => $request,
            ];

            $fileName   = strtoupper('prestations-patient-' . $client->id . '-' . now()->format('YmdHis') . '.pdf');
            $folderPath = 'storage/prestations-clients';
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }
            $footer = 'pdfs.reports.factures.footer';

            save_browser_shot_pdf(
                view: 'pdfs.prestations-by-clients.prestations-by-clients',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: $footer
            );

            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['message' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64     = base64_encode($pdfContent);

            return response()->json([
                'prestations' => $prestations,
                'client'      => $client,
                'user'        => $user,
                'base64'      => $base64,
                'url'         => $filePath,
                'filename'    => $fileName,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Une erreur est survenue lors de la génération du rapport.',
                'error'   => $e->getMessage()
            ], 500);
        }
    }


    /**
     * Generate and return a PDF report of invoices and prestations for a specific patient.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::get_facture_by_visit_type
     * @permission_desc Imprimer l'état des prestations par cadre de la prestation
     * @throws Throwable
     */
    public function get_facture_by_visit_type(Request $request)
    {
        $request->validate([
            'type_visite' => 'nullable',
        ]);

        DB::beginTransaction();

        try {
            $user = $request->user();

            if (!$user) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Utilisateur non authentifié.'
                ], 401);
            }

            $prestations = Prestation::with([
                'factures.regulations',
                'client',
                'consultant',
                'prestationables',
                'centre',
                'priseCharge',
                'payableBy'
            ])
                ->where('centre_id', $request->header('centre'))
                ->when($request->filled('type_visite'), function ($query) use ($request) {
                    $query->where('type_visite', $request->type_visite);
                });

            $typeVisiteValue = $request->type_visite;
            $typeVisiteLabel = TypeVisitePrestation::label($typeVisiteValue);

            $periodeTexte = null;

            if ($request->filled('facture_start') && $request->filled('facture_end')) {
                $startFacture = Carbon::parse($request->facture_start)->startOfDay();
                $endFacture   = Carbon::parse($request->facture_end)->endOfDay();

                $prestations->whereHas('factures', function ($q) use ($startFacture, $endFacture) {
                    $q->whereBetween('created_at', [$startFacture, $endFacture]);
                });

                $periodeTexte = "factures du {$startFacture->format('d/m/Y')} au {$endFacture->format('d/m/Y')}";
            }

            if ($request->filled('prestation_start') && $request->filled('prestation_end')) {
                $startPresta = Carbon::parse($request->prestation_start)->startOfDay();
                $endPresta   = Carbon::parse($request->prestation_end)->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$startPresta, $endPresta]);

                $periodeTexte = "du {$startPresta->format('d/m/Y')} au {$endPresta->format('d/m/Y')}";
            }

            if ($request->filled('date_reglement_start') && $request->filled('date_reglement_end')) {
                $startReg = Carbon::parse($request->date_reglement_start)->startOfDay();
                $endReg   = Carbon::parse($request->date_reglement_end)->endOfDay();
                $factureIds = \App\Models\Regulation::whereBetween('date', [$startReg, $endReg])
                    ->pluck('facture_id');

                $prestations->whereHas('factures', function ($q) use ($factureIds) {
                    $q->whereIn('id', $factureIds);
                });

                $periodeTexte = "règlements du {$startReg->format('d/m/Y')} au {$endReg->format('d/m/Y')}";
            }

            if (!$periodeTexte) {
                $todayStart = Carbon::today()->startOfDay();
                $todayEnd   = Carbon::today()->endOfDay();
                $prestations->whereBetween('prestations.created_at', [$todayStart, $todayEnd]);

                $periodeTexte = "du {$todayStart->format('d/m/Y')}";
            }

            $prestations = $prestations->orderBy('created_at', 'ASC')->get();

            if ($prestations->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $centre = Centre::find($request->header('centre'));
            $media  = $centre?->medias()->where('name', 'logo')->first();
            $titre  = "{$typeVisiteLabel} {$periodeTexte}";

            $data = [
                'prestations'       => $prestations,
                'logo'              => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'            => $centre,
                'titre'             => $titre,
                'type_visite'       => $typeVisiteValue,
                'type_visite_label' => $typeVisiteLabel,
                'user'              => $user,
                'request'           => $request,
            ];

            $fileName   = strtoupper('prestations-type-visite-' . ($typeVisiteValue ?? 'campagnes') . '-' . now()->format('YmdHis') . '.pdf');
            $folderPath = 'storage/prestations-visit-types';
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }
            $footer = 'pdfs.reports.factures.footer';

            save_browser_shot_pdf(
                view: 'pdfs.prestations-by-visit-type.prestations-by-visit-type',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: $footer
            );

            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['message' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64     = base64_encode($pdfContent);

            return response()->json([
                'prestations'       => $prestations,
                'type_visite'       => $typeVisiteValue,
                'type_visite_label' => $typeVisiteLabel,
                'user'              => $user,
                'base64'            => $base64,
                'url'               => url($filePath),
                'filename'          => $fileName,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Une erreur est survenue lors de la génération du rapport.',
                'error'   => $e->getMessage()
            ], 500);
        }
    }


    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::get_delivered_examens_by_date
     * @permission_desc Etats des resultats d'examens par statut
     * @throws Throwable
     */
    public function get_delivered_examens_by_date(Request $request)
    {
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : now()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : now()->endOfDay();

        $centreId = $request->header('centre') ?? $request->input('centre');

        $baseQuery = Prestation::query()
            ->where('type', TypePrestation::LABORATOIR->value)
            ->when($centreId, function ($query, $centreId) {
                return $query->where('centre_id', $centreId);
            });

        $faitsCount = (clone $baseQuery)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $prestationsARemettre = (clone $baseQuery)
            ->whereBetween('result_delivered_at', [$startDate, $endDate])
            ->get();

        $totalARemettreCount = $prestationsARemettre->count();

        $remisCount = $prestationsARemettre->filter(function ($prestation) {
            return in_array($prestation->state_examen, [5, 6, 9, 10]);
        })->count();

        $nonRemisCount = max(0, $totalARemettreCount - $remisCount);

        return response()->json([
            'period' => [
                'start' => $startDate->toDateTimeString(),
                'end'   => $endDate->toDateTimeString(),
            ],
            'filters' => [
                'centre_id' => $centreId,
            ],
            'statistics' => [
                'faits_count'      => $faitsCount,
                'a_remettre_count' => $totalARemettreCount,
                'remis_count'      => $remisCount,
                'non_remis_count'  => $nonRemisCount,
            ],
        ], 200);
    }

    /**
     * Update the status of exams for specified prestations.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @permission PrestationController::getStatsByDeliveryChannel
     * @permission_desc Statistiques des examens par canal de remise
     * @throws Throwable
     */
    public function getStatsByDeliveryChannel(Request $request)
    {
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::yesterday()->endOfDay();

        $centreId = $request->header('centre');

        $stats = DB::table('prestations')
            ->join('delivery_channels', 'prestations.delivery_channels_id', '=', 'delivery_channels.id')
            ->whereBetween('prestations.result_delivered_at', [$startDate, $endDate])
            ->when($centreId, function ($query, $centreId) {
                return $query->where('prestations.centre_id', $centreId);
            })
            ->select(
                'delivery_channels.id as delivery_channels_id',
                'delivery_channels.name as delivery_channel_name',
                DB::raw('count(prestations.id) as total_prestations')
            )
            ->groupBy('delivery_channels.id', 'delivery_channels.name')
            ->get();

        return response()->json([
            'period' => [
                'start' => $startDate->toDateTimeString(),
                'end' => $endDate->toDateTimeString(),
            ],
            'filters' => [
                'centre_id' => $centreId,
            ],
            'data' => $stats
        ]);
    }


    public function filterAssurancePaid($startDate, $endDate, $assurance = null)
    {
        $centreId = request()->header('centre');

        $factureFilter = function ($q) use ($startDate, $endDate) {
            $q->where('factures.type', 2)
                ->where('factures.state', StateFacture::ASSURANCE->value)
                ->whereBetween('factures.regulated_at', [$startDate, $endDate])
                ->orderBy('factures.regulated_at', 'asc');
        };

        return Prestation::where('prestations.centre_id', $centreId)
            ->whereHas('factures', $factureFilter)
            ->with([
                'factures' => $factureFilter,
                'actes', 'soins', 'consultations', 'hospitalisations',
                'products', 'examens', 'client', 'priseCharge.assureur', 'payableBy'
            ])
            ->when($assurance, fn($q) => $q->whereHas('priseCharge.assureur', fn($q) => $q->where('id', $assurance)));
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::printFactureAssurancePaid
     * @permission_desc Imprimer les factures déja réglées par assurance sur une période
     */
    public function printFactureAssurancePaid(Request $request)
    {
        $request->validate([
            'assurance' => ['required', 'exists:assureurs,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
        ]);

        $assurance = Assureur::find($request->assurance);
        $centre = Centre::find($request->header('centre'));

        $startDate = Carbon::parse($request->input("start_date"))->startOfDay();
        $endDate = Carbon::parse($request->input("end_date"))->endOfDay();


        $fileName = strtoupper('FACTURE-REGLE-DE-' . $assurance->nom . '-' . $startDate->format('d-m-Y') . '-' . $endDate->format('d-m-Y') . '.pdf');

        $folderPath = 'storage/facture-assurance-paid';
        $filePath   = $folderPath . '/' . $fileName;
        $footer = 'pdfs.reports.factures.footer';

        if (!is_dir($folderPath)) {
            mkdir($folderPath, 0755, true);
        }

        $prestations = $this->filterAssurancePaid(
            startDate: $startDate,
            endDate: $endDate,
            assurance: $request->input('assurance'),
        )->get();


        $factures = $prestations->flatMap(function ($prestation) use ($startDate, $endDate) {
            return $prestation->factures->filter(function ($facture) use ($startDate, $endDate) {
                return $facture->type == TypeRegulation::ASSURANCE->value
                    && $facture->state === StateFacture::ASSURANCE
                    && $facture->regulated_at
                    && Carbon::parse($facture->regulated_at)->between($startDate, $endDate);
            })->map(function ($facture) use ($prestation) {
                $facture->setRelation('prestation', $prestation);
                return $facture;
            });
        });

        $specialRegulationId = $factures->pluck('special_regulation_id')->filter()->first();

        $specialRegulation = SpecialRegulation::with('regulationMethod')
            ->when($specialRegulationId, function ($q) use ($specialRegulationId) {
                $q->where('id', $specialRegulationId);
            }, function ($q) use ($assurance, $centre, $startDate, $endDate) {
                $q->where('assureur_id', $assurance->id)
                    ->where('centre_id', $centre->id)
                    ->where('status', 'validated')
                    ->whereDate('start_date', '<=', $endDate->toDateString())
                    ->whereDate('end_date', '>=', $startDate->toDateString())
                    ->latest('id');
            })
            ->first();


        $centre = Centre::find($request->header('centre'));
        $factureAssurance = FactureAssuranceByCentre::where('centre_id', $centre->id)->first();
        $numero = FactureAssociate::max('id') ? FactureAssociate::max('id') + 1 : 1;
        $numeroPad = Str::padLeft((string) $numero, 4, '0');
        $month = now()->format('m');
        $year = now()->format('Y');
        $code = 'N°' . $numeroPad . $month . '/' . Str::upper($centre->reference) . '/' . $year;
        $media = $centre->medias()->where('name', 'logo')->first();

        $data = [
            'assurance' => $assurance,
            'prestations' => $prestations,
            'factures' => $factures,
            'code' => $code,
            'centre' => $centre,
            'logo' => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'factureAssurance' => $factureAssurance,
            'specialRegulation' => $specialRegulation,
        ];


        try {
            save_browser_shot_pdf(
                view: 'pdfs.facture-assurance-paid.facture-assurance-paid',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                footer: $footer,
                margins: [5, 5, 5, 5]
            );
        } catch (CouldNotTakeBrowsershot | Throwable $e) {
            Log::error($e->getMessage());
            return response()->json([
                'message' => __("Une erreur inattendue est survenue lors de la génération du PDF.")
            ], 400);
        }

        $totalAmount = $factures->sum(function ($facture) {
            return $facture->amount_pc / 100;
        });

        $facture = $assurance->factures()->create([
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'code' => $code,
            'amount' => $totalAmount,
            'date' => now(),
        ]);

        $facture->medias()->create([
            'name' => "FACTURE-ASSOCIATE",
            'disk' => 'public',
            'path' => 'facture-assurance/' . $fileName,
            'filename' => $fileName,
            'mimetype' => 'pdf',
            'extension' => 'pdf',
        ]);

        $pdfContent = file_get_contents($filePath);
        $base64 = base64_encode($pdfContent);

        return response()->json([
            'base64' => $base64,
            'filename' => $fileName
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::adjust
     * @permission_desc Ajuster les factures d'assurance en fonction de la prise en charges
     */
    public function adjust(Request $request, $prestationId)
    {
        $auth = auth()->user();

        $request->validate([
            'amount_insurance' => 'required|numeric|min:0',
            'amount_insured' => 'required|numeric|min:0',
            'amount_remise' => 'nullable|numeric|min:0',
            'description' => 'required|string',
            'payable_by_file_url' => 'required|file|mimes:pdf|max:10240',
        ]);

        DB::beginTransaction();
        try {
            $prestation = Prestation::findOrFail($prestationId);
            $facture = Facture::where('prestation_id', $prestationId)->first();

            if (!$facture) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Aucune facture associée à cette prestation.'
                ], Response::HTTP_NOT_FOUND);
            }

            if ($facture->regulations()->exists()) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Impossible de modifier ou d\'ajuster cette prestation car des règlements ont déjà été enregistrés sur la facture associée.'
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $filePath = null;
            $path = null;

            if ($request->hasFile('payable_by_file_url')) {
                $file = $request->file('payable_by_file_url');
                $path = $file->store('factures/ajustements', 'public');
                $filePath = $path;
            }

            $amountInsurance = $request->input('amount_insurance');
            $amountInsured = $request->input('amount_insured');

            $factureUpdateData = [
                'description' => $request->input('description'),
            ];

            if ($amountInsurance > 0) {
                $factureUpdateData['amount_insurance'] = $amountInsurance;
                $factureUpdateData['amount_pc'] = $amountInsurance;
            }

            if ($amountInsured > 0) {
                $factureUpdateData['amount_insured'] = $amountInsured;
                $factureUpdateData['amount_client'] = $amountInsured;
            }

            if ($filePath) {
                $factureUpdateData['payable_by_file_url'] = $filePath;
            }

            if ($request->has('amount_remise') && $request->input('amount_remise') > 0) {
                $factureUpdateData['amount_remise'] = $request->input('amount_remise');
            }

            $facture->update($factureUpdateData);

            $prestation->update([
                'adjusted_at' => now(),
                'adjusted_by' => $auth->id ?? null,
                'is_adjustable' => true,
            ]);

            $adjustmentHistory = FactureAdjustmentHistory::create([
                'facture_id' => $facture->id,
                'prestation_id' => $prestation->id,
                'amount_insurance' => $amountInsurance > 0 ? $amountInsurance : $facture->amount_insurance,
                'amount_insured' => $amountInsured > 0 ? $amountInsured : $facture->amount_insured,
                'payable_by_file_url' => $filePath ?? $facture->payable_by_file_url,
                'description' => $request->input('description'),
                'adjusted_by' => $auth->id ?? null,
            ]);

            if ($request->hasFile('payable_by_file_url')) {
                $file = $request->file('payable_by_file_url');

                $adjustmentHistory->medias()->create([
                    'name'      => $file->getClientOriginalName(),
                    'disk'      => 'public',
                    'path'      => $path,
                    'filename'  => $file->hashName(),
                    'mimetype'  => $file->getMimeType(),
                    'extension' => $file->getClientOriginalExtension(),
                ]);
            }

            $recipients = ReportRecipient::all();

            foreach ($recipients as $recipient) {
                $recipient->notify(new FactureAdjustedNotification($facture, $auth));
            }

            DB::commit();

            return response()->json([
                'message' => __('Facture ajustée avec succès !'),
                'facture' => $facture->fresh(),
                'prestation' => $prestation->fresh(),
            ]);

        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            return response()->json([
                'message' => 'Erreur lors de l\'ajustement : ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::saveMotifContentieux
     * @permission_desc Enregistrer le motif de contentieux et ajuster les factures d'assurance en fonction de la prise en charge
     */
    public function saveMotifContentieux(Request $request)
    {
        $validated = $request->validate([
            'facture_ids' => ['required', 'array', 'min:1'],
            'facture_ids.*' => ['integer', 'exists:factures,id'],
            'motif_contentieux' => ['required', 'string', 'max:255'],
        ]);

        DB::beginTransaction();
        try {
            Facture::whereIn('id', $validated['facture_ids'])->update([
                'motif_contentieux' => $validated['motif_contentieux'],
                'motif_contentieux_at' => now(),
                'motif_contentieux_by' => auth()->id(),
                'contentieux' => true,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Motif de contentieux enregistré avec succès.',
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur enregistrement motif contentieux: ' . $e->getMessage());

            return response()->json([
                'message' => 'Erreur lors de l\'enregistrement du motif.',
            ], 500);
        }
    }

    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::resetValidationFactures
     * @permission_desc Réinitialiser la validation des factures et recalculer le statut de règlement de la prestation
     */
    public function resetValidationFactures(Request $request)
    {
        $validated = $request->validate([
            'facture_ids' => ['required', 'array', 'min:1'],
            'facture_ids.*' => ['integer', 'exists:factures,id'],
            'motif' => ['required', 'string', 'max:255'],
        ]);

        DB::beginTransaction();
        try {
            $factures = Facture::with('prestation.prestationables')
                ->whereIn('id', $validated['facture_ids'])
                ->get();

            $now = now();
            $userId = auth()->id();

            foreach ($factures as $facture) {
                $restoredAmountPc = $facture->previous_amount_pc ?? $facture->amount_pc;
                $specialRegulationId = $facture->special_regulation_id;

                if ($specialRegulationId) {
                    SpecialRegulation::where('id', $specialRegulationId)
                        ->update(['status' => 'failed']);
                }

                $isAssurance = !empty($facture->prestation?->assureur_id)
                    || !empty($facture->prestation?->prise_charge_id)
                    || !empty($facture->prise_charge_id);
                $isClientAssoci = !empty($facture->prestation?->payable_by);

                if ($isAssurance) {
                    $facture->regulations()->where('is_for_assurance', true)->delete();
                } elseif ($isClientAssoci) {
                    $facture->regulations()->where('is_for_client_associ', true)->delete();
                } else {
                    $facture->regulations()->where('is_for_client', true)->delete();
                }

                $remainingPaid = (float) ($facture->regulations()
                        ->where('regulations.state', '!=', StatusRegulation::CANCELLED->value)
                        ->sum('regulations.amount') / 100);

                $hasActiveRegulation = $facture->regulations()
                    ->where('regulations.state', '!=', StatusRegulation::CANCELLED->value)
                    ->exists();

                if ($hasActiveRegulation) {
                    $factureRegulatedState = StateFacture::PARTIALLY_PAID->value;
                } elseif ($isAssurance) {
                    $factureRegulatedState = StateFacture::SETTLEMENT_PENDING->value;
                } elseif ($isClientAssoci) {
                    $factureRegulatedState = 1;
                } else {
                    $factureRegulatedState = 0;
                }

                $facture->update([
                    'reset_validation_motif' => $validated['motif'],
                    'reset_validation_at' => $now,
                    'reset_validation_by' => $userId,
                    'is_regulated' => $hasActiveRegulation,
                    'regulated' => $factureRegulatedState,
                    'state' => 2,
                    'regulated_at' => null,
                    'amount_pc' => $restoredAmountPc,
                    'previous_amount_pc' => null,
                    'amount_contested' => 0,
                    'amount_paid' => $remainingPaid,
                    'amount_ir' => 0,
                    'amount_received' => 0,
                    'amount_prorate' => 0,
                    'others_amount_excluded' => 0,
                    'special_regulation_id' => null,
                ]);

                if ($facture->prestation) {
                    if ($hasActiveRegulation) {
                        $prestationRegulatedState = StateFacture::PARTIALLY_PAID->value;
                    } elseif ($isAssurance) {
                        $prestationRegulatedState = StateFacture::SETTLEMENT_PENDING->value;
                    } elseif ($isClientAssoci) {
                        $prestationRegulatedState = 1;
                    } else {
                        $prestationRegulatedState = StateFacture::SETTLEMENT_PENDING->value;
                    }

                    $facture->prestation->update([
                        'regulated' => $prestationRegulatedState,
                    ]);

                    $facture->prestation->prestationables()->update([
                        'amount_prorate' => 0,
                        'amount_contested' => 0,
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'message' => 'Validation réinitialisée avec succès.',
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur réinitialisation validation factures: ' . $e->getMessage());

            return response()->json([
                'message' => 'Erreur lors de la réinitialisation de la validation.',
            ], 500);
        }
    }


    /**
     * @param Request $request
     * @return JsonResponse
     *
     * @permission PrestationController::facture_is_special_patient
     * @permission_desc Facturer un patient spécial
     */
    public function facture_is_special_patient(Request $request)
    {

    }









}
