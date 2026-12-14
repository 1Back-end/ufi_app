<?php

namespace App\Http\Controllers;

use App\Enums\StateExamen;
use App\Exports\ExamenExport;
use App\Exports\FournisseurExport;
use App\Http\Requests\ExamenRequest;
use App\Models\Centre;
use App\Models\ElementPaillasse;
use App\Models\Examen;
use App\Models\FamilyExam;
use App\Models\Paillasse;
use App\Models\Prestation;
use App\Models\Quotation;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;


/**
 * @permission_category Gestion des examens
 * @permission_module Gestion du laboratoire
 */
class ExamenController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return JsonResponse
     *
     * @permission ExamenController::index
     * @permission_desc Afficher la liste des examens
     */
    public function index()
    {
        return response()->json(
            Examen::with([
                'paillasse',
                'subFamilyExam',
                'typePrelevement',
                'tubePrelevement',
                'kbPrelevement',
                'techniqueAnalysis',
                'elementPaillasses',
                'elementPaillasses.typeResult',
                'elementPaillasses.group_populations'
            ])
                ->when(request('search'), function ($query) {
                    $query->where('name', 'like', '%' . request('search') . '%')
                        ->orWhere('name1', 'like', '%' . request('search') . '%')
                        ->orWhere('name2', 'like', '%' . request('search') . '%')
                        ->orWhere('name3', 'like', '%' . request('search') . '%')
                        ->orWhere('name4', 'like', '%' . request('search') . '%')
                        ->orWhereHas('paillasse', function ($query) {
                            $query->whereLike('name', '%' . request('search') . '%');
                        });
                })
                ->when(request('not_count_elt_paillasse'), function($query) {
                    $query->whereDoesntHave('elementPaillasses');
                })
                ->orderBy('name')
                ->paginate(
                    perPage: request('per_page', 25),
                    page: request('page', 1)
                )
        );
    }

    /**
     * Store a newly created examen in storage.
     *
     * @param ExamenRequest $request
     * @return JsonResponse
     *
     * @permission ExamenController::store
     * @permission_desc Ajout d’un examen
     * @throws \Throwable
     */
    public function store(ExamenRequest $request)
    {
        DB::beginTransaction();
        try {
            $examen = Examen::create($request->validated());

            foreach ($request->input('technique_analysis', []) as $item) {
                $examen->techniqueAnalysis()->attach($item['id'], [
                    'type' => $item['default'],
                ]);
            }

            foreach ($request->input('elements', []) as $item) {
                $element = $examen->elementPaillasses()->create($item);

                foreach ($item['normal_values'] as $normal_value) {
                    $element->group_populations()->attach($normal_value['populate_id'], [
                        'value' => $normal_value['value'],
                        'value_max' => $normal_value['value_max'],
                        'sign' => $normal_value['sign'],
                    ]);
                }
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error($e->getMessage());
            return response()->json([
                'message' => "Erreur lors de l'ajout de l'examen",
                'error' => $e->getMessage(),
            ], 500);
        }
        DB::commit();

        return response()->json([
            'message' => 'Examen created successfully'
        ], ResponseAlias::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     *
     * @param  Examen  $examen
     * @return Examen
     *
     * @permission ExamenController::show
     * @permission_desc Afficher un examen
     */
    public function show(Examen $examen)
    {
        return $examen->load([
            'paillasse',
            'subFamilyExam',
            'typePrelevement',
            'tubePrelevement',
            'kbPrelevement',
            'techniqueAnalysis',
            'elementPaillasses',
            'elementPaillasses.group_populations',
            'elementPaillasses.typeResult',
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param ExamenRequest $request
     * @param Examen $examen
     * @return JsonResponse
     *
     * @permission ExamenController::update
     * @permission_desc Mettre a jour un examen
     * @throws \Throwable
     */
    public function update(ExamenRequest $request, Examen $examen)
    {
        DB::beginTransaction();
        try {
            $examen->update($request->validated());
            Log::info('Technique analysis reçu :', $request->input('technique_analysis', []));

            $examen->techniqueAnalysis()->detach();
            foreach ($request->input('technique_analysis', []) as $item) {
                $examen->techniqueAnalysis()->attach($item['id'], [
                    'type' => $item['default'],
                ]);
            }

            $elementPaillasse = $examen->elementPaillasses()->pluck('id')->toArray();
            $eltPaillasseIds = Arr::pluck($request->input('elements', []), 'id');
            $eltPaillasseDiff = array_diff($elementPaillasse, $eltPaillasseIds);
            ElementPaillasse::whereIn('id', $eltPaillasseDiff)->delete();

            foreach ($request->input('elements', []) as $item) {
                $element = ElementPaillasse::find($item['id']);

                if (!$element) {
                    $element = $examen->elementPaillasses()->create($item);
                }

                $element->update($item);

                $element->group_populations()->detach();
                foreach ($item['normal_values'] as $normal_value) {
                    $element->group_populations()->attach($normal_value['populate_id'], [
                        'value' => $normal_value['value'],
                        'value_max' => $normal_value['value_max'],
                        'sign' => $normal_value['sign'],
                    ]);
                }
            }
        }
        catch (Exception $e) {
            DB::rollBack();
            Log::error($e->getMessage());
            Log::error($e->getLine());
            return response()->json([
                'message' => "Erreur lors de l'ajout de l'examen",
                'error' => $e->getMessage(),
            ], 500);
        }
        DB::commit();

        return response()->json([
            'message' => 'Examen updated successfully'
        ], ResponseAlias::HTTP_OK);
    }

    /**
     * Remove the specified examen from storage.
     *
     * @param Examen $examen
     * @return JsonResponse
     *
     * @permission ExamenController::destroy
     * @permission_desc Supprimer un examen
     */
    public function destroy(Examen $examen)
    {
        $examen->elementPaillasses()->delete();
        $examen->delete();

        return response()->json();
    }

    /**
     * @param Examen $examen
     * @param Prestation $prestation
     * @return JsonResponse
     *
     * @permission ExamenController::prelevement
     * @permission_desc Effectuer un prélèvement d’un examen
     */
    public function prelevement(Examen $examen, Prestation $prestation)
    {
        $userId = auth()->id();
        $now = now();

        $prestation->update([
            'prelevate_at'  => $now,
            'prelevated_by' => $userId,
            'updated_by' => auth()->id(),
        ]);

        $pivot = $prestation->examens()->find($examen->id)->pivot;
        $prelevements = $pivot->prelevements ?? [];

        $currentCount = $pivot->prelevement_count ?? 0;

        $updateData = [
            'is_preleve'        => true,
            'prelevate_at'      => $now,
            'prelevated_by'     => $userId,
            'prelevement_count' => $currentCount + 1,
            'prelevements'      => [
                ...$prelevements,
                [
                    'id'           => (string) str()->uuid(),
                    'cancel'       => false,
                    'preleve_date' => $now,
                    'user_id'      => $userId,
                ]
            ]
        ];

        if ($currentCount >= 1) {
            $updateData['is_repreleve']   = true;
            $updateData['repreleve_date'] = $now;
        }

        $prestation->examens()->updateExistingPivot($examen->id, $updateData);

        return response()->json([
            'message' => 'Examen prelevement successfully',
        ], ResponseAlias::HTTP_OK);
    }

    /**
     * @param Prestation $prestation
     * @return JsonResponse
     *
     * @permission ExamenController::prelevementAll
     * @permission_desc Effectuer un prélèvement de tous les examens d’une prestation
     */
    public function prelevementAll(Request $request)
    {
        $request->validate([
            'data' => ['required', 'array'],
            'data.*.prestation_id' => ['required', 'exists:prestations,id'],
            'data.*.examens' => ['required', 'array'],
            'data.*.examens.*' => ['required', 'exists:examens,id'],
        ]);

        $userId = auth()->id();
        $now = now();

        foreach ($request->data as $data) {
            $prestation = Prestation::find($data['prestation_id']);

            $newDeliveryDate = $this->calculateResultDeliveryDate($data['examens']);

            $prestation->update([
                'prelevate_at'        => $now,
                'prelevated_by'       => $userId,
                'result_delivered_at' => $newDeliveryDate,
                'updated_by' => auth()->id(),
            ]);

            foreach ($data['examens'] as $examenId) {
                $pivot = $prestation->examens()->find($examenId)->pivot;
                $prelevements = $pivot->prelevements ?? [];

                $currentCount = ($pivot->prelevement_count ?? 0) + 1;

                $updateData = [
                    'prelevate_at'      => now(),
                    'prelevated_by'     => $userId,
                    'is_preleve'        => true,
                    'prelevement_count' => $currentCount,
                    'prelevements'      => [
                        ...$prelevements,
                        [
                            'id'           => (string) str()->uuid(),
                            'cancel'       => false,
                            'preleve_date' => now(),
                        ]
                    ]
                ];

                if ($currentCount > 1) {
                    $updateData['is_repreleve']   = true;
                    $updateData['repreleve_date'] = now();
                }
                $prestation->examens()->updateExistingPivot($examenId, $updateData);
            }
        }

        return response()->json([
            'message' => 'All examens prelevement successfully',
        ]);
    }

    /**
     * Calcule la date de rendu des résultats basée sur la durée maximale des examens.
     * Règle : Date du jour + durée maximale - 1
     *
     * @param array $examens (accepte un tableau d'IDs ou un tableau d'objets)
     * @return \Carbon\Carbon
     */
    private function calculateResultDeliveryDate(array $examens): \Carbon\Carbon
    {
        $maxDays = 0;

        foreach ($examens as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : $item;
            if (!$id) {
                continue;
            }
            $examen = \App\Models\Examen::find($id);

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
     * @param Prestation $prestation
     * @param Examen $examen
     * @param Request $request
     * @return JsonResponse
     *
     * @permission ExamenController::cancelPrelevement
     * @permission_desc Annuler un prélèvement d’un examen
     */
    public function cancelPrelevement(Prestation $prestation, Examen $examen, Request $request)
    {
        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'uuid'],
        ]);

        foreach ($request->input('ids') as $id) {
            $prelevements = $prestation->examens()->find($examen->id)->pivot->prelevements;

            if (!$prelevements) {
                return response()->json([
                    'message' => 'No prelevements found for this examen',
                ], ResponseAlias::HTTP_NOT_FOUND);
            }

            $prestation->examens()->updateExistingPivot($examen->id, [
                'prelevements' => array_map(function ($prelevement) use ($id) {
                    if ($prelevement['id'] === $id) {
                        $prelevement['cancel'] = true;
                        $prelevement['cancel_date'] = now();
                    }
                    return $prelevement;
                }, $prelevements)
            ]);
        }

        return response()->json([
            'message' => 'Prelevements cancelled successfully',
            'prestation' => $prestation->load([
                'payableBy:id,nomcomplet_client',
                'client',
                'consultant:id,nomcomplet',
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
            ])
        ], ResponseAlias::HTTP_OK);
    }



    /**
     * @param Prestation $prestation
     * @param Examen $examen
     * @param Request $request
     * @return JsonResponse
     *
     * @permission ExamenController::PrintTarifaireActes
     * @permission_desc Imprimer le tarifaire des examens
     */
    public function PrintTarifaireActes(Request $request)
    {
        $centre = Centre::find($request->header('centre'));

        if (!$centre || !in_array($centre->reference, ['GTLABO', 'AM_TSG'])) {
            return response()->json([
                'error'   => 'Accès refusé',
                'message' => 'Veuillez vous connecter au centre GTLABO ou AM_TSG'
            ], 403);
        }
        DB::beginTransaction();

        try {

            $familles_examens = FamilyExam::with(['examens' => function ($query) {
                $query->orderBy('name')
                    ->with(['typePrelevement', 'tubePrelevement']);
            }])
                ->orderBy('order', 'asc')
                ->get();

            $familles_examens = $familles_examens->filter(fn($famille) => $famille->examens->count() > 0);
            $media  = $centre->medias()->where('name', 'logo')->first();

            $data = [
                'title' => 'Tarifaire des examens',
                'familles_examens' => $familles_examens,
                'logo'        => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'      => $centre,
            ];


            // Nom du fichier et dossier
            $fileName   = 'TARIFAIRE-GLOBAL-DES-EXAMENS-' . now()->format('YmdHis') . '.pdf';
            $folderPath = "storage/tarifaires-examens";
            $filePath   = $folderPath . '/' . $fileName;

            // Création du dossier si nécessaire
            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            $footer = 'pdfs.reports.factures.footer';

            // Génération du PDF
            save_browser_shot_pdf(
                view: 'pdfs.tarifaires-examens.tarifaires-examens', // Vue Blade
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [10, 10, 10, 10],
                format: 'A4',
                footer: $footer,
            );

            // Vérifier si le PDF a été généré
            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['error' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64 = base64_encode($pdfContent);

            return response()->json([
                'base64'   => $base64,
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Une erreur est survenue',
                'message' => $e->getMessage()
            ], 500);
        }
    }


    /**
     * @param Prestation $prestation
     * @param Examen $examen
     * @param Request $request
     * @return JsonResponse
     *
     * @permission ExamenController::PrintTarifaireActesBy_Assurance
     * @permission_desc Imprimer le tarifaire des examens par taux de cotations
     */
    public function PrintTarifaireActesBy_Assurance(Request $request, $quotationId)
    {

        $centre = Centre::find($request->header('centre'));

        if (!$centre || !in_array($centre->reference, ['GTLABO', 'AM_TSG'])) {
            return response()->json([
                'error'   => 'Accès refusé',
                'message' => 'Veuillez vous connecter au centre GTLABO ou AM_TSG'
            ], 403);
        }
        $quotation = Quotation::find($quotationId);

        if (!$quotation) {
            return response()->json([
                'error'   => 'Cotation introuvable',
                'message' => 'Veuillez fournir un ID de cotation valide.'
            ], 404);
        }
        DB::beginTransaction();

        try {

            $familles_examens = FamilyExam::with(['examens' => function ($query) {
                $query->orderBy('name')
                    ->with(['typePrelevement', 'tubePrelevement']);
            }])
                ->orderBy('order', 'asc')
                ->get();

            $familles_examens = $familles_examens->filter(fn($famille) => $famille->examens->count() > 0);
            $media  = $centre->medias()->where('name', 'logo')->first();

            $data = [
                'title'            => 'Tarifaire des examens par assurance',
                'familles_examens' => $familles_examens,
                'logo'        => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'      => $centre,
                'quotation'        => $quotation,
            ];


            $fileName   = 'TARIFAIRE-ASSURANCE-' . $quotation->code . '-' . now()->format('YmdHis') . '.pdf';
            $folderPath = "storage/tarifaires-examens-for-assurance";
            $filePath   = $folderPath . '/' . $fileName;

            // Création du dossier si nécessaire
            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            $footer = 'pdfs.reports.factures.footer';

            // Génération du PDF
            save_browser_shot_pdf(
                view: 'pdfs.tarifaires-examens-for-assurance.tarifaires-examens-for-assurance',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [10, 10, 10, 10],
                format: 'A4',
                footer: $footer,
            );

            // Vérifier si le PDF a été généré
            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['error' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64 = base64_encode($pdfContent);

            return response()->json([
                'base64'   => $base64,
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Une erreur est survenue',
                'message' => $e->getMessage()
            ], 500);
        }
    }


    /**
     * @param Prestation $prestation
     * @param Examen $examen
     * @param Request $request
     * @return JsonResponse
     *
     * @permission ExamenController::PrintTarifaireActesBy_Paillasse
     * @permission_desc Imprimer le tarifaire des examens par paillasses
     */
    public function PrintTarifaireActesBy_Paillasse(Request $request, $paillasesId)
    {
        $centre = Centre::find($request->header('centre'));

        if (!$centre || !in_array($centre->reference, ['GTLABO', 'AM_TSG'])) {
            return response()->json([
                'error'   => 'Accès refusé',
                'message' => 'Veuillez vous connecter au centre GTLABO ou AM_TSG'
            ], 403);
        }

        $paillasse = $paillasesId ? Paillasse::find($paillasesId) : null;

        if ($paillasesId && !$paillasse) {
            return response()->json([
                'error'   => 'Paillasse introuvable',
                'message' => 'Veuillez fournir un ID de paillasse valide.'
            ], 404);
        }

        if ($paillasesId && !$paillasse) {
            return response()->json([
                'error'   => 'Paillasse introuvable',
                'message' => 'Veuillez fournir un ID de paillasse valide.'
            ], 404);
        }

        DB::beginTransaction();

        try {
            $familles_examens = FamilyExam::with(['examens' => function ($query) use ($paillasesId) {
                $query->orderBy('name')
                    ->with(['typePrelevement', 'tubePrelevement']);

                if ($paillasesId) {
                    $query->where('paillasse_id', $paillasesId);
                }
            }])
                ->orderBy('order', 'asc')
                ->get();

            $familles_examens = $familles_examens->filter(fn($famille) => $famille->examens->count() > 0);
            $media  = $centre->medias()->where('name', 'logo')->first();

            $data = [
                'title'            => 'Tarifaire des examens par paillasse',
                'familles_examens' => $familles_examens,
                'logo'             => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'           => $centre,
                'paillasse'        => $paillasse,
            ];

            $paillasseNameSuffix = $paillasse ? '-' . strtoupper($paillasse->name) : '-GLOBAL';
            $fileName   = 'TARIFAIRE-PAILLASSE' . $paillasseNameSuffix . '-' . now()->format('YmdHis') . '.pdf';
            $folderPath = "storage/tarifaires-examens-for-paillasse";
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            $footer = 'pdfs.reports.factures.footer';

            save_browser_shot_pdf(
                view: 'pdfs.tarifaires-examens-for-paillasses.tarifaires-examens-for-paillasses',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [10, 10, 10, 10],
                format: 'A4',
                footer: $footer,
            );

            if (!file_exists($filePath)) {
                DB::rollBack();
                return response()->json(['error' => 'Le fichier PDF n\'a pas été généré.'], 500);
            }

            DB::commit();

            $pdfContent = file_get_contents($filePath);
            $base64 = base64_encode($pdfContent);

            return response()->json([
                'base64'   => $base64,
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error'   => 'Une erreur est survenue',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @param Prestation $prestation
     * @param Examen $examen
     * @param Request $request
     * @return JsonResponse
     *
     * @permission ExamenController::export_in_excel
     * @permission_desc Exporter la liste des examens en Excel
     */
    public function export_in_excel(Request $request)
    {
        try {
            $fileName = strtoupper('LISTE-DES-EXAMENS-' . Carbon::now()->format('Y-m-d') . '.xlsx');

            Excel::store(new ExamenExport(), $fileName, 'exportexamens');

            return response()->json([
                "message" => "Exportation des données effectuée avec succès",
                "filename" => $fileName,
                "url" => Storage::disk('exportexamens')->url($fileName)
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                "message" => "Erreur lors de l'exportation des données",
                "error" => $e->getMessage()
            ], 500);
        }
    }

    public function get_resultats_by_chanal_delivey(Request $request)
    {
        $startDate = $request->input('start_date', now()->subDay()->startOfDay()->toDateTimeString());
        $endDate = $request->input('end_date', now()->endOfDay()->toDateTimeString());

        $query = Prestation::query()
            ->select(
                'delivery_channels_id',
                DB::raw('DATE(result_delivered_at) as delivery_date'),
                DB::raw('count(*) as total')
            )
            ->with('delivery_chanel')
            ->whereNotNull('delivery_channels_id')
            ->whereNotNull('result_delivered_at')
            ->whereBetween('result_delivered_at', [$startDate, $endDate]);

        $stats = $query->groupBy('delivery_channels_id', DB::raw('DATE(result_delivered_at)'))
            ->orderBy('delivery_date', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

}
