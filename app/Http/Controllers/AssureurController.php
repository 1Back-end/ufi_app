<?php

namespace App\Http\Controllers;

use App\Enums\AssureurType;
use App\Exports\AssureurExport;
use App\Exports\AssureurSearchExport;
use App\Imports\ActesImport;
use App\Imports\AssurancesImport;
use Illuminate\Http\Request;
use App\Models\Assureur;
use App\Models\User;
use App\Models\Centre;
use App\Models\Quotation;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @permission_category Gestion des assurances
 * @permission_module Gestion des prestations
 */
class AssureurController extends Controller

{
    public function import(Request $request)
    {

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv',
        ]);

        try {
            Excel::import(new AssurancesImport(), $request->file('file'));
            return response()->json(['message' => 'Importation réussie.']);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Erreur : ' . $e->getMessage()], 500);
        }
    }
    /**
     * Display a listing of the resource.
     * @permission AssureurController::export
     * @permission_desc Exporter les données des assureurs
     */
    public function export()
    {
        $fileName = 'assureurs-' . Carbon::now()->format('Y-m-d') . '.xlsx';

        Excel::store(new AssureurExport(), $fileName, 'exportassureurs');

        return response()->json([
            "message" => "Exportation des données effectuée avec succès",
            "filename" => $fileName,
            "url" => Storage::disk('exportassureurs')->url($fileName)
        ]);
    }
    /**
     * Display a listing of the resource.
     * @permission AssureurController::index
     * @permission_desc Afficher la liste des assurances
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->integer('limit', 25);
            $page    = $request->integer('page', 1);
            $search  = trim((string) $request->input('search', ''));

            $assureurs = Assureur::with([
                'actes',
                'hospitalisations',
                'consultations',
                'soins',
                'createdBy',
            ])
                ->when($request->has('is_active'), function ($query) use ($request) {
                    $query->where('is_active', $request->boolean('is_active'));
                })
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('ref', 'like', "%{$search}%")
                            ->orWhere('nom', 'like', "%{$search}%")
                            ->orWhere('nom_abrege', 'like', "%{$search}%")
                            ->orWhere('adresse', 'like', "%{$search}%")
                            ->orWhere('tel', 'like', "%{$search}%")
                            ->orWhere('tel1', 'like', "%{$search}%")
                            ->orWhere('code_quotation', 'like', "%{$search}%")
                            ->orWhere('Reg_com', 'like', "%{$search}%")
                            ->orWhere('num_com', 'like', "%{$search}%")
                            ->orWhere('bp', 'like', "%{$search}%")
                            ->orWhere('fax', 'like', "%{$search}%")
                            ->orWhere('code_type', 'like', "%{$search}%")
                            ->orWhere('code_main', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('status', 'like', "%{$search}%")
                            ->orWhere('ref_assur_principal', 'like', "%{$search}%");
                    });
                })
                ->orderBy('nom', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);

            return response()->json([
                'data'         => $assureurs->items(),
                'current_page' => $assureurs->currentPage(),
                'last_page'    => $assureurs->lastPage(),
                'total'        => $assureurs->total(),
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la récupération des assureurs.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
    /**
     * Display a listing of the resource.
     * @permission AssureurController::show
     * @permission_desc Afficher les détails d'une assurance
     */
    public function show(int $id): JsonResponse
    {
        try {
            $assureur = Assureur::with([
                'quotation',
                'assureurPrincipal',
            ])->find($id);

            if (!$assureur) {
                return response()->json([
                    'message' => 'Assureur introuvable.',
                ], 404);
            }

            return response()->json([
                'data' => $assureur,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => "Erreur lors de la récupération de l'assureur.",
                'error'   => app()->hasDebugModeEnabled() ? $e->getMessage() : null,
            ], 500);
        }
    }
    /**
     * Display a listing of the resource.
     * @permission AssureurController::store
     * @permission_desc Créer une assurance
     */
    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'nom' => ['required', 'string'],
                'nom_abrege' => ['nullable', 'string'],
                'adresse' => ['required', 'string'],
                'tel' => ['required', 'string', 'unique:assureurs,tel'],
                'tel1' => ['nullable', 'string'],
                'code_quotation' => ['required', 'exists:quotations,id'],
                'Reg_com' => ['nullable', 'string', 'unique:assureurs,Reg_com'],
                'num_com' => ['nullable', 'string', 'unique:assureurs,num_com'],
                'bp' => ['nullable', 'string'],
                'fax' => ['nullable', 'string'],
                'code_type' => ['required', 'string', Rule::enum(AssureurType::class)],
                'code_main' => ['nullable', 'string', 'required_if:code_type,' . AssureurType::SECONDARY->value],
                'ref_assur_principal' => ['nullable', 'prohibited_if:code_type,' . AssureurType::MAIN->value],
                'email' => ['nullable', 'email', 'unique:assureurs,email'],
                'BM' => ['nullable', 'in:1,0'],
                'taux_retenu' => ['nullable', 'string'],
                'number_facture' => ['nullable', 'string', 'unique:assureurs,number_facture'],
                'is_checked' => ['nullable', 'boolean'],
                'tva' => ['nullable', 'string'],
                'is_tva' => ['nullable', 'boolean'],
            ]);

            if ($data['code_type'] === AssureurType::SECONDARY->value) {
                $assureurPrincipalId = Assureur::where('ref', $data['code_main'])
                    ->where('code_type', AssureurType::MAIN->value)
                    ->value('id');

                if (!$assureurPrincipalId) {
                    return response()->json([
                        'message' => 'Assureur principal introuvable pour le code fourni.',
                    ], 400);
                }

                $data['ref_assur_principal'] = $assureurPrincipalId;
            }

            $data['ref'] = 'ASS' . now()->format('ymdHis') . random_int(10, 99);
            $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
            $data['created_by'] = auth()->id();

            $assureur = Assureur::create($data);

            return response()->json([
                'message' => 'Assureur créé avec succès.',
                'assureur' => $assureur,
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Données invalides, veuillez vérifier le formulaire.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Impossible de créer l’assureur pour le moment.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission AssureurController::update
     * @permission_desc Modifier une assurance
     */
    public function update(Request $request, $id)
    {
        try {
            $assureur = Assureur::where('id', $id)->first();

            if (!$assureur) {
                return response()->json([
                    'message' => 'Assureur introuvable.',
                ], 404);
            }

            $data = $request->validate([
                'nom' => ['required', 'string'],
                'nom_abrege' => ['nullable', 'string'],
                'adresse' => ['required', 'string'],
                'tel' => ['required', 'string', Rule::unique('assureurs', 'tel')->ignore($assureur->id)],
                'tel1' => ['nullable', 'string'],
                'code_quotation' => ['required', 'exists:quotations,id'],
                'Reg_com' => ['nullable', 'string', Rule::unique('assureurs', 'Reg_com')->ignore($assureur->id)],
                'num_com' => ['nullable', 'string', Rule::unique('assureurs', 'num_com')->ignore($assureur->id)],
                'bp' => ['nullable', 'string'],
                'fax' => ['nullable', 'string'],
                'code_type' => ['required', 'string', Rule::enum(AssureurType::class)],
                'code_main' => ['nullable', 'string', 'required_if:code_type,' . AssureurType::SECONDARY->value],
                'ref_assur_principal' => ['nullable', 'prohibited_if:code_type,' . AssureurType::MAIN->value],
                'email' => ['nullable', 'email', Rule::unique('assureurs', 'email')->ignore($assureur->id)],
                'BM' => ['nullable', 'in:1,0'],
                'taux_retenu' => ['nullable', 'string'],
                'number_facture' => ['nullable', 'string', Rule::unique('assureurs', 'number_facture')->ignore($assureur->id)],
                'is_checked' => ['nullable', 'boolean'],
                'tva' => ['nullable', 'string'],
                'is_tva' => ['nullable', 'boolean'],
                'is_active' => ['nullable', 'boolean'],
            ]);

            if ($data['code_type'] === AssureurType::MAIN->value) {
                $data['code_main'] = null;
                $data['ref_assur_principal'] = null;
            }

            if ($data['code_type'] === AssureurType::SECONDARY->value) {
                $assureurPrincipalId = Assureur::where('ref', $data['code_main'])
                    ->where('code_type', AssureurType::MAIN->value)
                    ->where('id', '!=', $assureur->id)
                    ->value('id');

                if (!$assureurPrincipalId) {
                    return response()->json([
                        'message' => 'Assureur principal introuvable pour le code fourni.',
                    ], 400);
                }

                $data['ref_assur_principal'] = $assureurPrincipalId;
            }

            $data['is_active'] = $request->has('is_active')
                ? $request->boolean('is_active')
                : $assureur->is_active;
            $data['updated_by'] = auth()->id();

            $assureur->update($data);

            return response()->json([
                'message' => 'Assureur mis à jour avec succès.',
                'assureur' => $assureur->fresh(),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Données invalides, veuillez vérifier le formulaire.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Impossible de mettre à jour l’assureur pour le moment.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     *
     * @permission AssureurController::getAssureursPrincipaux
     * @permission_desc Afficher la liste des assurances principales
     */
    public function getAssureursPrincipaux(Request $request)
    {
        try {
            $search = trim((string) $request->query('search', ''));
            $isActiveParam = $request->query('is_active');

            $query = Assureur::where('code_type', AssureurType::MAIN->value);

            if ($isActiveParam !== null && strtolower((string) $isActiveParam) !== 'all') {
                $query->where('is_active', $request->boolean('is_active'));
            } else {
                $query->where('is_active', true);
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('nom', 'LIKE', "%{$search}%")
                        ->orWhere('ref', 'LIKE', "%{$search}%");
                });
            }

            $assureursPrincipaux = $query
                ->orderBy('nom', 'asc')
                ->get(['id', 'nom', 'ref', 'is_active']);

            return response()->json([
                'message' => 'Assureurs principaux récupérés avec succès.',
                'assureurs_principals' => $assureursPrincipaux,
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Une erreur est survenue lors de la récupération des assureurs principaux.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission AssureurController::updateStatus
     * @permission_desc Activer/Désactiver une assurance
     */
    public function updateStatus(Request $request, $id)
    {
        try {
            $assureur = Assureur::where('id', $id)->first();

            if (!$assureur) {
                return response()->json([
                    'message' => 'Assurance introuvable.',
                ], 404);
            }

            $validated = $request->validate([
                'is_active' => ['nullable', 'boolean'],
            ]);

            $newStatus = array_key_exists('is_active', $validated)
                ? $request->boolean('is_active')
                : !$assureur->is_active;

            $assureur->update([
                'is_active'  => $newStatus,
                'updated_by' => auth()->id(),
            ]);

            return response()->json([
                'message' => $newStatus
                    ? 'Assurance activée avec succès.'
                    : 'Assurance désactivée avec succès.',
                'data'    => $assureur->fresh(),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la mise à jour du statut de l’assurance.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
    public function getQuotationCode($id)
    {
        $assureur = Assureur::with('quotation')->find($id);

        if (!$assureur) {
            return response()->json(['message' => 'Assureur non trouvé'], 404);
        }

        return response()->json([
            'quotation_id' => $assureur->quotation?->id,
            'quotation_taux' => $assureur->quotation?->taux,
        ]);
    }
    public function getHospitalisations($id)
    {
        $assureur = Assureur::find($id);
        if (!$assureur) {
            return response()->json(['message' => 'Assureur non trouvé'], 404);
        }
        $hospitalisations = $assureur->hospitalisations->map(function ($hospitalisation) {
            return [
                'name' => $hospitalisation->name,
                'pu_default' => $hospitalisation->pu_default,
                'pu' => $hospitalisation->pivot->pu,
            ];
        });

        return response()->json($hospitalisations);
    }
}
