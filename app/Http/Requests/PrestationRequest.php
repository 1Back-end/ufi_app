<?php

namespace App\Http\Requests;

use App\Enums\DayOfWeek;
use App\Enums\TypePrestation;
use App\Enums\TypeSalle;
use App\Enums\TypeVisitePrestation;
use App\Models\Acte;
use App\Models\Consultant;
use App\Models\ConsultantDisponibilite;
use App\Models\Consultation;
use App\Models\OpsTblHospitalisation;
use App\Models\Prestation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Mockery\Matcher\Type;
use PHPUnit\Framework\Exception;
use Symfony\Component\HttpFoundation\Response;

class PrestationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', new Enum(TypePrestation::class)],
            'is_special' => [
                'nullable',
                'boolean',
                function ($attribute, $value, $fail) {
                    if (!$this->boolean('is_special') || !$this->input('consultant_id') || !$this->input('type')) {
                        return;
                    }

                    $exists = \App\Models\ConsultantPrestationShare::where('consultant_id', $this->input('consultant_id'))
                        ->where('prestation_type_id', $this->input('type'))
                        ->where('context', 'special_patient')
                        ->where('is_active', true)
                        ->exists();

                    if (!$exists) {
                        $fail(__("Le médecin n'a pas de configuration patient spécial active pour cette prestation."));
                    }
                },
            ],
            'type_visite' => [
                'nullable',
                new Enum(TypeVisitePrestation::class),
                function ($attribute, $value, $fail) {
                    $typesVisiteSociete = [
                        TypeVisitePrestation::SYSTEMATIQUE->value,
                        TypeVisitePrestation::EMBAUCHE->value
                    ];
                    if (in_array($value, $typesVisiteSociete)) {
                        $clientId = $this->input('client_id');
                        if ($clientId) {
                            $client = \App\Models\Client::find($clientId);
                            if (!$client || empty($client->societe_id)) {
                                $fail(__("Le client sélectionné doit obligatoirement être rattaché à une société pour cette prestation."));
                            }
                        }
                    }
                },
            ],
            'prise_charge_id' => ['nullable', 'exists:prise_en_charges,id'],
            'client_id' => ['required', 'exists:clients,id'],
            'delivery_channels_id' => [
                Rule::requiredIf(fn() => $this->input('type') == TypePrestation::LABORATOIR->value),
                'nullable',
                'exists:delivery_channels,id',
                function ($attribute, $value, $fail) {
                    if (!$value) {
                        return;
                    }

                    $channel = \App\Models\DeliveryChannel::find($value);
                    if (!$channel) {
                        return;
                    }

                    $clientId = $this->input('client_id');
                    if (!$clientId) {
                        return;
                    }

                    $client = \App\Models\Client::find($clientId);
                    if (!$client) {
                        return;
                    }

                    $slug = strtolower($channel->slug ?? $channel->name);

                    if (str_contains($slug, 'whatsapp') && empty($client->tel_whatsapp)) {
                        $fail(__("Le client sélectionné ne possède pas de numéro WhatsApp pour ce canal."));
                    }

                    if (str_contains($slug, 'email') && empty($client->email)) {
                        $fail(__("Le client sélectionné ne possède pas d'adresse e-mail pour ce canal."));
                    }
                },
            ],
            'consultant_id' => [Rule::requiredIf(fn() => TypePrestation::PRODUITS->value != $this->input('type') && TypePrestation::LABORATOIR->value != $this->input('type')), 'nullable', 'exists:consultants,id'],
            'payable_by' => ['nullable', 'exists:clients,id'],
            'payable_by_file' => [Rule::requiredIf($this->input('payable_by') && !$this->input('payable_by_file_url')), 'file'],
            'payable_by_file_update' => ['boolean'],
            'programmation_date' => ['required', 'date'],
            'apply_prelevement' => ["nullable", 'boolean'],
            // Actes
            'actes' => ['nullable', 'array', 'required_if:type,' . TypePrestation::ACTES->value],
            'actes.*.id' => ['integer', 'required_if:type,' . TypePrestation::ACTES->value, 'exists:actes,id'],
            'actes.*.remise' => ['min:0', 'numeric', 'min:0', 'max:100'],
            'actes.*.quantity' => ['integer', 'required_if:type,' . TypePrestation::ACTES->value, 'min:1'],
            'actes.*.date_rdv' => ['required_if:type,' . TypePrestation::ACTES->value,],
            'actes.*.pu' => ['required_if:type,' . TypePrestation::ACTES->value],
            'actes.*.b' => ['required_if:type,' . TypePrestation::ACTES->value],
            'actes.*.k_modulateur' => ['required_if:type,' . TypePrestation::ACTES->value],
            'actes.*.day_of_week' => ['required_if:type,' . TypePrestation::ACTES->value, 'integer'],
            // Soins
            'soins' => ['nullable', 'array', 'required_if:type,' . TypePrestation::SOINS->value,],
            'soins.*.id' => ['integer', 'required_if:type,' . TypePrestation::SOINS->value, 'exists:soins,id'],
            'soins.*.remise' => ['min:0', 'numeric', 'max:100'],
            'soins.*.nbr_days' => ['integer', 'required_if:type,' . TypePrestation::SOINS->value, 'min:1'],
            'soins.*.type_salle' => ['required_if:type,' . TypePrestation::SOINS->value, new Enum(TypeSalle::class)],
            'soins.*.honoraire' => ['integer', 'required_if:type,' . TypePrestation::SOINS->value,],
            'soins.*.pu' => ['required_if:type,' . TypePrestation::SOINS->value,],
            // Consultations
            'consultations' => ['nullable', 'array', 'required_if:type,' . TypePrestation::CONSULTATIONS->value],
            'consultations.*.id' => ['integer', 'required_if:type,' . TypePrestation::CONSULTATIONS->value, 'exists:consultations,id'],
            'consultations.*.remise' => ['min:0', 'numeric', 'max:100'],
            'consultations.*.quantity' => ['integer', 'required_if:type,' . TypePrestation::CONSULTATIONS->value, 'min:1'],
            'consultations.*.date_rdv' => ['required_if:type,' . TypePrestation::CONSULTATIONS->value, 'date'],
            'consultations.*.pu' => ['required_if:type,' . TypePrestation::CONSULTATIONS->value],
            'consultations.*.day_of_week' => ['required_if:type,' . TypePrestation::CONSULTATIONS->value, 'integer'],
            // Hospitalisation
            'hospitalisations' => ['nullable', 'array', 'required_if:type,' . TypePrestation::HOSPITALISATION->value],
            'hospitalisations.*.id' => ['integer', 'required_if:type,' . TypePrestation::HOSPITALISATION->value, 'exists:ops_tbl_hospitalisation,id'],
            'hospitalisations.*.remise' => ['min:0', 'numeric', 'max:100'],
            'hospitalisations.*.quantity' => ['integer', 'required_if:type,' . TypePrestation::HOSPITALISATION->value, 'min:1'],
            'hospitalisations.*.date_rdv' => ['required_if:type,' . TypePrestation::HOSPITALISATION->value, 'date'],
            'hospitalisations.*.pu' => ['required_if:type,' . TypePrestation::HOSPITALISATION->value],
            // Products
            'products' => ['nullable', 'array', 'required_if:type,' . TypePrestation::PRODUITS->value],
            'products*.id' => ['integer', 'required_if:type,' . TypePrestation::PRODUITS->value, 'exists:prodcuts,id'],
            'products*.remise' => ['min:0', 'numeric', 'max:100'],
            'products*.quantity' => ['integer', 'required_if:type,' . TypePrestation::PRODUITS->value, 'min:1'],
            'products*.price' => ['required_if:type,' . TypePrestation::PRODUITS->value, 'min:1'],
            // Examens
            'examens' => ['nullable', 'array', 'required_if:type,' . TypePrestation::LABORATOIR->value],
            'examens.*.id' => ['integer', 'required_if:type,' . TypePrestation::LABORATOIR->value, 'exists:examens,id'],
            'examens.*.remise' => ['min:0', 'numeric', 'max:100'],
            'examens.*.quantity' => ['integer', 'required_if:type,' . TypePrestation::LABORATOIR->value, 'min:1'],
            'examens.*.price' => ['required_if:type,' . TypePrestation::LABORATOIR->value, 'min:1'],
            'examens.*.b' => ['required_if:type,' . TypePrestation::LABORATOIR->value, 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_special.boolean' => __("Le champ prestation spéciale doit être un booléen."),
            'actes.*.date_rdv.required' => __("La date de rendez-vous est requise !"),
            'soins.*.date_rdv.required' => __("La date de rendez-vous est requise !"),
            'consultations.*.date_rdv.required' => __("La date de rendez-vous est requise !"),
            'soins.*.type_salle.required' => __("Le type de salle est requis !"),
            'soins.*.honoraire.required' => __("L'honoraire est requis !"),
            'soins.*.nbr_days.required' => __("Le nombre de jours est requis !"),
            'actes.*.quantity.required' => __("La quantité est requise !"),
            'consultations.*.quantity.required' => __("La quantité est requise !"),
            'actes.*.remise.required' => __("La remise est requise !"),
            'soins.*.remise.required' => __("La remise est requise !"),
            'consultations.*.remise.required' => __("La remise est requise !"),
            'actes.*.id.required' => __("L'acte est requis !"),
            'soins.*.id.required' => __("Le soin est requis !"),
            'consultations.*.id.required' => __("La consultation est requise !"),
            'actes.*.id.exists' => __("L'acte n'existe pas !"),
            'soins.*.id.exists' => __("Le soin n'existe pas !"),
            'consultations.*.id.exists' => __("La consultation n'existe pas !"),
            'payable_by.exists' => __("Le client n'existe pas !"),
            'client_id.exists' => __("Le client n'existe pas !"),
            'consultant_id.exists' => __("Le consultant n'existe pas !"),
            'payable_by_file.required' => __("Vous devez télécharger un justificatif, pour une prestation payable par un client associé !"),
            'payable_by_file.file' => __("Vous devez téléchargé un fichier !"),
            'hospitalisations.required' => __("Vous devez choisir les hospitalisations, lorsque le type de prestation est HOSPITALISATION !"),
            'hospitalisations.*.id.required' => __("L'hospitalisation est requise !"),
            'hospitalisations.*.id.exists' => __("L'hospitalisation n'existe pas !"),
            'hospitalisations.*.date_rdv.required' => __("La date de rendez-vous est requise !"),
            'products.required' => __("Vous devez choisir les produits, lorsque le type de prestation est PRODUITS !"),
            'products.*.id.required' => __("Le produit est requis !"),
            'products.*.id.exists' => __("Le produit n'existe pas !"),
            'products.*.quantity.required' => __("La quantité est requise !"),
            'products.*.remise.required' => __("La remise est requise !"),
            'examens.required' => __("Vous devez choisir les examens, lorsque le type de prestation est LABORATOIRE !"),
            'examens.*.id.required' => __("L'examen est requis !"),
            'examens.*.id.exists' => __("L'examen n'existe pas !"),
            'examens.*.quantity.required' => __("La quantité est requise !"),
            'examens.*.remise.required' => __("La remise est requise !"),
        ];
    }

    /**
     * @return array|void
     */
    public function validateRdvDate(?int $prestationId = null)
    {
        switch ($this->type) {
            case TypePrestation::ACTES->value:
                $errorConflit = [];

                $consultant = Consultant::find($this->consultant_id);

                if ($consultant && !$consultant->can_consult_out_of_schedule) {
                    $hasDisponibilites = ConsultantDisponibilite::where('consultant_id', $this->consultant_id)
                        ->where('is_deleted', false)
                        ->exists();

                    if ($hasDisponibilites) {
                        foreach ($this->actes as $item) {
                            $acte = Acte::find($item['id']);
                            $date_rdv = Carbon::createFromTimeString($item['date_rdv']);

                            $dayOfWeek = $item['day_of_week'] ?? $date_rdv->dayOfWeekIso;
                            $timeRdv = $date_rdv->format('H:i:s');

                            $isAvailable = ConsultantDisponibilite::where('consultant_id', $this->consultant_id)
                                ->where('is_deleted', false)
                                ->where('jour', $dayOfWeek)
                                ->where('heure_debut', '<=', $timeRdv)
                                ->where('heure_fin', '>=', $timeRdv)
                                ->exists();

                            if (!$isAvailable) {
                                $dayName = DayOfWeek::tryFrom($dayOfWeek)?->label() ?? '';
                                $errorConflit = [
                                    'message' => __("Le consultant n'est pas disponible le {$dayName} à cette heure ({$date_rdv->format('H:i')})."),
                                    'actes'   => $acte
                                ];
                                break;
                            }
                        }
                    }
                }

                if (!empty($errorConflit)) {
                    return $errorConflit;
                }

                $prestations = Prestation::whereRegulated(0)
                    ->where(function (Builder $query) {
                        $query->where('consultant_id', $this->consultant_id)
                            ->orWhere('client_id', $this->client_id);
                    })
                    ->when($prestationId, function (Builder $query) use ($prestationId) {
                        $query->where('id', '!=', $prestationId);
                    })
                    ->get();

                foreach ($prestations as $prestation) {
                    foreach ($this->actes as $item) {
                        $acte = Acte::find($item['id']);
                        $date_rdv = Carbon::createFromTimeString($item['date_rdv']);

                        $acteSearch = $prestation->actes()
                            ->wherePivot('date_rdv', '<=', $date_rdv)
                            ->wherePivot('date_rdv_end', '>=', $date_rdv)
                            ->first();

                        if ($acteSearch) {
                            $errorConflit = [
                                'message' => __("Ce consultant ou ce client a déjà un rendez-vous à cette période du {$acteSearch->pivot->date_rdv} au {$acteSearch->pivot->date_rdv_end}"),
                                'actes'   => $acteSearch
                            ];
                            break;
                        }
                    }

                    if (!empty($errorConflit)) {
                        break;
                    }
                }

                if (!empty($errorConflit)) {
                    return $errorConflit;
                }

                break;
            case TypePrestation::SOINS->value:
            case TypePrestation::LABORATOIR->value:
            case TypePrestation::CAMPAGNE->value:
            case TypePrestation::PRODUITS->value:
                break;
            case TypePrestation::CONSULTATIONS->value:
                $errorConflit = [];

                $consultant = Consultant::find($this->consultant_id);

                if ($consultant && !$consultant->can_consult_out_of_schedule) {
                    $hasDisponibilites = ConsultantDisponibilite::where('consultant_id', $this->consultant_id)
                        ->where('is_deleted', false)
                        ->exists();

                    if ($hasDisponibilites) {
                        foreach ($this->consultations as $item) {
                            $consultation = Consultation::find($item['id']);
                            $date_rdv = Carbon::createFromTimeString($item['date_rdv']);
                            $dayOfWeek = $item['day_of_week'] ?? $date_rdv->dayOfWeekIso;
                            $timeRdv = $date_rdv->format('H:i:s');

                            $isAvailable = ConsultantDisponibilite::where('consultant_id', $this->consultant_id)
                                ->where('is_deleted', false)
                                ->where('jour', $dayOfWeek)
                                ->where('heure_debut', '<=', $timeRdv)
                                ->where('heure_fin', '>=', $timeRdv)
                                ->exists();

                            if (!$isAvailable) {
                                $dayName = DayOfWeek::tryFrom($dayOfWeek)?->label() ?? '';
                                $errorConflit = [
                                    'message' => __("Le consultant n'est pas disponible le {$dayName} à cette heure ({$date_rdv->format('H:i')})."),
                                    'consultation' => $consultation
                                ];
                                break;
                            }
                        }
                    }
                }

                if (!empty($errorConflit)) {
                    return $errorConflit;
                }

                $prestations = Prestation::whereRegulated(0)
                    ->where(function (Builder $query) {
                        $query->where('consultant_id', $this->consultant_id)
                            ->orWhere('client_id', $this->client_id);
                    })
                    ->when($prestationId, function (Builder $query) use ($prestationId) {
                        $query->where('id', '!=', $prestationId);
                    })
                    ->get();

                foreach ($prestations as $prestation) {
                    foreach ($this->consultations as $item) {
                        $consultation = Consultation::find($item['id']);
                        $date_rdv = Carbon::createFromTimeString($item['date_rdv']);

                        $consultationSearch = $prestation->consultations()
                            ->wherePivot('date_rdv', '<=', $date_rdv)
                            ->wherePivot('date_rdv_end', '>=', $date_rdv)
                            ->first();

                        if ($consultationSearch) {
                            $errorConflit = [
                                'message' => __("Ce consultant ou ce client a déjà un rendez-vous à cette période du {$consultationSearch->pivot->date_rdv} au {$consultationSearch->pivot->date_rdv_end}"),
                                'consultation' => $consultationSearch
                            ];
                            break;
                        }
                    }

                    if (!empty($errorConflit)) {
                        break;
                    }
                }

                if (!empty($errorConflit)) {
                    return $errorConflit;
                }
                break;
            case TypePrestation::HOSPITALISATION->value:
                $prestations = Prestation::whereRegulated(0)
                    ->where(function (Builder $query) {
                        $query->where('consultant_id', $this->consultant_id)
                            ->orWhere('client_id', $this->client_id);
                    })
                    ->when($prestationId, function (Builder $query) use ($prestationId) {
                        $query->where('id', '!=', $prestationId);
                    })
                    ->get();

                $errorConflit = [];
                foreach ($prestations as $prestation) {
                    foreach ($this->hospitalisations as $item) {
                        $hospitalisation = OpsTblHospitalisation::find($item['id']);
                        $date_rdv = Carbon::createFromTimeString($item['date_rdv']);
                        $hospitalisationSearch = $prestation->hospitalisations()
                            ->wherePivot('date_rdv', '<=', $date_rdv)
                            ->wherePivot('date_rdv_end', '>=', $date_rdv)
                            ->first();

                        if ($hospitalisationSearch) {
                            $errorConflit = [
                                'message' => __("Ce consultant ou Ce client a déjà un rendez-vous à cette période du {$hospitalisationSearch->pivot->date_rdv} au {$hospitalisationSearch->pivot->date_rdv_end}"),
                                'hospitalisation' => $hospitalisationSearch
                            ];
                            break;
                        }
                    }
                    if ($errorConflit) break;
                }

                if ($errorConflit) {
                    return $errorConflit;
                }

                break;
            default:
                throw new Exception("Ce type de prestation n'est pas encore implémenté", Response::HTTP_BAD_REQUEST);
        }
    }
}
