<?php

namespace App\Http\Controllers;

use App\Enums\InputType;
use App\Enums\StateExamen;
use App\Enums\TypePrestation;
use App\Http\Requests\ResultRequest;
use App\Models\ElementPaillasse;
use App\Models\Examen;
use App\Models\Prestation;
use App\Models\Prestationable;
use App\Models\Result;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
/**
 * @permission_category Gestion des résultats d'examens
 * @permission_module Gestion du laboratoire
 */
class ResultController extends Controller
{
    /**
     * @param ResultRequest $request
     * @return JsonResponse
     *
     * @permission ResultController::store
     * @permission_desc Enregistrer un résultat
     * @throws Throwable
     */
    public function store(ResultRequest $request)
    {
        Log::info($request->all());

        $hasAtLeastOneValue = false;
        foreach ($request->data as $data) {
            foreach ($data['results'] as $result) {
                if (!empty($result['result_machine']) || (is_numeric($result['result_machine']) && $result['result_machine'] == 0)) {
                    $hasAtLeastOneValue = true;
                    break 2;
                }
            }
        }

        if (!$hasAtLeastOneValue) {
            return response()->json([
                "message" => __("Vous devez saisir au moins un résultat avant d'enregistrer !")
            ], 422);
        }
        $userId = auth()->id();

        DB::beginTransaction();
        try {
            foreach ($request->data as $data) {
                $prestation = Prestation::find($data['prestation_id']);
                if (!$prestation) {
                    continue;
                }

                $prestation->update([
                    'updated_by' => $userId,
                ]);

                foreach ($data['results'] as $result) {
                    if (empty($result['result_machine']) && !(is_numeric($result['result_machine']) && $result['result_machine'] == 0)) {
                        Result::where('prestation_id', $prestation->id)
                            ->where('element_paillasse_id', $result['element_paillasse_id'])
                            ->where('groupe_population_id', $result['groupe_population_id'])
                            ->delete();

                        continue;
                    }

                    $element = ElementPaillasse::find($result['element_paillasse_id']);
                    $prestationable = Prestationable::where('prestation_id', $prestation->id)
                        ->where('prestationable_type', Examen::class)
                        ->where('prestationable_id', $element->examen_id)
                        ->first();

                    $resultExist = Result::where('prestation_id', $prestation->id)
                        ->where('element_paillasse_id', $result['element_paillasse_id'])
                        ->where('groupe_population_id', $result['groupe_population_id'])
                        ->first();

                    if ($element->typeResult->type != InputType::COMMENT->value) {

                        if ($resultExist) {
                            $oldValue = $resultExist->result_machine;
                            $newValue = $result['result_machine'];

                            if ($oldValue != $newValue) {
                                $prestationable->update([
                                    'status_examen' => StateExamen::PENDING->value,
                                    'entered_by'    => auth()->id(),
                                    'entered_at'    => now(),
                                ]);
                            }

                            $resultExist->update($result);

                            if ($prestationable) {
                                $prestationable->update([
                                    'is_result_entered' => true,
                                    'entered_by'        => auth()->id(),
                                    'entered_at'        => now(),
                                ]);
                            }
                            continue;
                        }

                        if (!in_array($prestationable->status_examen, [
                            StateExamen::VALIDATED->value,
                            StateExamen::PRINTED->value
                        ])) {
                            $prestationable->update([
                                'status_examen' => StateExamen::PENDING->value,
                                'entered_by'    => auth()->id(),
                                'entered_at'    => now(),
                            ]);
                        }
                    }

                    if ($resultExist) {
                        $resultExist->update($result);

                        if ($prestationable) {
                            $prestationable->update([
                                'is_result_entered' => true,
                                'entered_by'        => auth()->id(),
                                'entered_at'        => now(),
                            ]);
                        }
                        continue;
                    }

                    Result::create([
                        ...$result,
                        'prestation_id' => $prestation->id,
                    ]);

                    if ($prestationable) {
                        $prestationable->update([
                            'is_result_entered' => true,
                            'entered_by'        => auth()->id(),
                            'entered_at'        => now(),
                        ]);
                    }
                }
            }
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error($e->getMessage());

            return response()->json([
                "message" => __("Une erreur est survenue lors d'enregistrement des resultats !")
            ], 500);
        }
        DB::commit();

        return response()->json([
            "message" => __("Le(s) résultat(s) a été ajouté avec succès !")
        ], 201);
    }

    /**
     * @param ResultRequest $request
     * @return JsonResponse
     *
     * @permission ResultsController::update
     * @permission_desc Changer le status des résultats des examens
     */
    public function status(Request $request)
    {
        $request->validate([
            'data' => ['required', 'array'],
            'data.*.prestation_id' => ['required', 'integer', 'exists:prestations,id'],
            'data.*.examen_ids' => ['required', 'array'],
            'data.*.examen_ids.*' => ['required', 'integer', 'exists:examens,id'],
            'data.*.status' => ['required', 'string'],
        ]);

        $userId = auth()->id();

        DB::beginTransaction();
        try {
            foreach ($request->data as $data) {
                $prestation = Prestation::find($data['prestation_id']);

                if (!$prestation) {
                    continue;
                }

                $prestation->update([
                    'updated_by' => $userId,
                ]);

                foreach ($data['examen_ids'] as $examen_id) {
                    $prestationable = Prestationable::where('prestation_id', $prestation->id)
                        ->where('prestationable_type', Examen::class)
                        ->where('prestationable_id', $examen_id)
                        ->first();

                    if (!$prestationable) {
                        continue;
                    }

                    $prestationable->update([
                        'status_examen' => $data['status'],
                    ]);

                    if ($data['status'] === StateExamen::CREATED->value) {
                        $examen = Examen::find($examen_id);
                        $eltIds = $examen ? $examen->elementPaillasses()->pluck('id')->toArray() : [];

                        if (!empty($eltIds)) {
                            Result::where('prestation_id', $prestation->id)
                                ->whereIn('element_paillasse_id', $eltIds)
                                ->forceDelete();
                        }
                    }
                }
            }

            DB::commit();

            return response()->json([
                "message" => __("Le status des examens a été modifié avec succès !")
            ], 202);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error($e->getMessage());

            return response()->json([
                "message" => __("Une erreur est survenue lors de la mise à jour du statut des examens !")
            ], 500);
        }
    }

    /**
     * @param ResultRequest $request
     * @return JsonResponse
     *
     * @permission ResultsController::validate
     * @permission_desc Valider le resultat des examens
     */
    public function validate(Request $request)
    {
        $request->validate([
            'data' => ['required', 'array'],
            'data.*.prestation_id' => ['required', 'integer', 'exists:prestations,id'],
            'data.*.examen_ids' => ['required', 'array'],
            'data.*.examen_ids.*' => ['required', 'integer', 'exists:examens,id'],
        ]);

        foreach ($request->data as $data) {
            $prestation = Prestation::find($data['prestation_id']);
            $hasUpdated = false;

            foreach ($data['examen_ids'] as $examen_id) {
                $prestationable = Prestationable::where('prestation_id', $prestation->id)
                    ->where('prestationable_type', Examen::class)
                    ->where('prestationable_id', $examen_id)
                    ->first();

                if ($prestationable && $prestationable->status_examen === StateExamen::PENDING->value) {
                    $prestationable->update([
                        'status_examen' => StateExamen::VALIDATED->value,
                        'validated_at' => now(),
                        'validated_by' => auth()->id(),
                    ]);
                    $hasUpdated = true;
                }
            }

            if ($hasUpdated) {
                $prestation->update([
                    'validated_at' => now(),
                    'validated_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);
            }
        }

        return response()->json([
            "message" => __("Le(s) résultat(s) a été validé(s) avec succès !")
        ], 202);
    }

    /**
     * @param ResultRequest $request
     * @return JsonResponse
     *
     * @permission ResultsController::cancel
     * @permission_desc Annuler la validation du resultat des examens
     */
    public function cancel(Request $request)
    {
        $request->validate([
            'data'                 => ['required', 'array'],
            'data.*.prestation_id' => ['required', 'integer', 'exists:prestations,id'],
            'data.*.examen_ids'    => ['required', 'array'],
            'data.*.examen_ids.*'  => ['required', 'integer', 'exists:examens,id'],
        ]);

        try {
            foreach ($request->data as $data) {
                $prestation = Prestation::find($data['prestation_id']);

                foreach ($data['examen_ids'] as $examen_id) {
                    $prestationable = Prestationable::where('prestation_id', $prestation->id)
                        ->where('prestationable_type', Examen::class)
                        ->where('prestationable_id', $examen_id)
                        ->first();

                    if ($prestationable) {
                        $prestationable->update([
                            'status_examen' => StateExamen::CANCELLED->value,
                            'cancelled_at'  => now(),
                            'cancelled_by'  => auth()->id(),
                        ]);
                    }

                    $examen = Examen::find($examen_id);
                    if (!$examen) {
                        continue;
                    }

                    foreach ($examen->elementPaillasses as $elementPaillasse) {
                        Result::where('prestation_id', $prestation->id)
                            ->where('element_paillasse_id', $elementPaillasse->id)
                            ->forceDelete();
                    }
                }

                if ($prestation) {
                    $prestation->update([
                        'cancelled_at' => now(),
                        'cancelled_by' => auth()->id(),
                        'updated_by'   => auth()->id(),
                    ]);
                }
            }

            return response()->json([
                'message' => __('Le resultat a été annuler avec succès !'),
            ], 202);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'debug'   => [
                    'exception' => get_class($e),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                    'payload'   => $request->all(),
                ],
            ], 500);
        }
    }

    /**
     * Summary of destroy
     * @param Result $result
     * @return JsonResponse
     *
     * @permission ResultController::destroy
     * @permission_desc Supprimer un résultat
     */
    public function destroy(Result $result)
    {
        $result->delete();

        return response()->json();
    }
}
