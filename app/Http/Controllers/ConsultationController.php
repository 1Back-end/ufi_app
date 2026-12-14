<?php

namespace App\Http\Controllers;

use App\Models\Assurable;
use App\Models\Assureur;
use App\Models\Centre;
use App\Models\Consultation;
use App\Models\Typeconsultation;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * @permission_category Gestion des consultations
 * @permission_module Paramètres Facturations
 */
class ConsultationController extends Controller
{
    /**
     * Display a listing of the resource.
     * @permission ConsultationController::index
     * @permission_desc Afficher les consultations avec pagination
     */
    public function index(Request $request)
    {
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);
        $search = $request->input('search');

        $query = Consultation::with(['typeconsultation', 'createdBy', 'updatedBy'])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%$search%")
                        ->orWhereHas('typeconsultation', function ($rel) use ($search) {
                            $rel->where('name', 'like', "%$search%");
                        });
                });
            })
            ->orderBy('name', 'asc')
            ->paginate(perPage: $perPage, page: $page);

        return response()->json([
            'data' => $query->items(),
            'current_page' => $query->currentPage(),
            'last_page' => $query->lastPage(),
            'total' => $query->total(),
        ]);
    }


    /**
     * Display a listing of the resource.
     * @permission ConsultationController::store
     * @permission_desc Créer une consultation
     */
    public function store(Request $request)
    {
        $auth = auth()->user();

        $data = $request->validate([
            'typeconsultation_id' => ['required', 'exists:typeconsultations,id'],
            'pu_default' => ['required', 'integer'],
            'pu' => ['required', 'integer'],
            'name' => ['required', 'string', 'unique:consultations,name'],
            'validation_date' => ['required', 'integer'],
            'is_used_for_commission' => ['nullable', 'boolean'],
        ]);

        $data['created_by'] = $auth->id;

        $consultation = Consultation::create($data);

        return response()->json([
            'data' => $consultation,
            'message' => 'Consultation enregistrée avec succès'
        ]);
    }


    /**
     * Display a listing of the resource.
     * @permission ConsultationController::update
     * @permission_desc Modifier une consultation
     */
    public function update(Request $request, string $id)
    {
        $auth = auth()->user();

        $data = $request->validate([
            'typeconsultation_id' => ['required', 'exists:typeconsultations,id'],
            'pu' => ['required', 'integer'],
            'pu_default' => ['required', 'integer'],
            'name' => ['required', 'string', Rule::unique('consultations', 'name')->ignore($id),],
            'validation_date' => ['required', 'integer'],
            'is_used_for_commission' => ['nullable', 'boolean'],
        ]);

        $consultation = Consultation::where('is_deleted', false)
            ->findOrFail($id);

        $data['updated_by'] = $auth->id;

        $consultation->update($data);

        return response()->json([
            'data' => $consultation,
            'message' => 'Consultation mise à jour avec succès.'
        ]);
    }

    /**
     * Display a listing of the resource.
     * @permission ConsultationController::updateStatus
     * @permission_desc Activer/Désactiver une consultation
     */
    public function updateStatus(Request $request, $id)
    {
        $consultation = Consultation::findOrFail($id);

        $consultation->is_active = !$consultation->is_active;
        $consultation->save();

        return response()->json([
            'data'    => $consultation->fresh(['createdBy', 'updatedBy']),
            'message' => $consultation->is_active
                ? 'Statut activé avec succès'
                : 'Statut désactivé avec succès',
        ], 200);
    }


    /**
     * Display a listing of the resource.
     * @permission ConsultationController::Tarifications
     * @permission_desc Imprimer la tarification des consultations
     */
    public function Tarifications(Request $request)
    {
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Centre non fourni'
            ], 400);
        }

        $centre = Centre::find($centreId);

        if (!$centre) {
            return response()->json([
                'message' => 'Centre introuvable'
            ], 404);
        }

        if (!$centre->is_acte_recommendation_center) {
            return response()->json([
                'message' => "Impossible d'imprimer, veuillez vous connecter au centre médical"
            ], 403);
        }
        DB::beginTransaction();

        try {
            $media = $centre->medias()->where('name', 'logo')->first();

            $types = Typeconsultation::with([
                'consultations' => function ($query) {
                    $query->where('is_active', true)
                        ->orderBy('name', 'asc');
                },
            ])
                ->where('is_active', true)
                ->orderBy('order', 'asc')
                ->get()
                ->filter(fn ($type) => $type->consultations->count() > 0)
                ->values();

            $data = [
                'title'  => 'Tarifaire des consultations',
                'types'  => $types,
                'logo'   => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre' => $centre,
            ];


            $fileName = strtoupper('tarifaire-consultations-' . now()->format('YmdHis')) . '.pdf';
            $folderPath = "storage/tarifaire-consultations";
            $filePath   = $folderPath . '/' . $fileName;

            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            save_browser_shot_pdf(
                view: 'pdfs.tarif-consultations.tarif-consultations',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                format: 'A4',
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
                'error' => 'Une erreur est survenue',
                'message' => $e->getMessage()
            ], 500);
        }
    }

}
