<?php

namespace App\Http\Controllers;

use App\Models\Assureur;
use Illuminate\Http\Request;
use App\Models\Quotation;
use Illuminate\Validation\Rule;

/**
 * @permission_category Gestion des quotations
 * @permission_module Paramètres Applicatifs
 */
class QuotationController extends Controller
{

    /**
     * Display a listing of the resource.
     * @permission QuotationController::index
     * @permission_desc Afficher la liste des taux de quotation
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->integer('limit', 25);
            $page    = $request->integer('page', 1);
            $search  = trim((string) $request->input('search', ''));

            $query = Quotation::with([
                'creator:id,email,nom_utilisateur',
                'updater:id,email,nom_utilisateur',
            ])
                ->when($request->has('is_active'), function ($q) use ($request) {
                    $q->where('is_active', $request->boolean('is_active'));
                })
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($subQ) use ($search) {
                        $subQ->where('code', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhere('taux', 'like', "%{$search}%")
                            ->orWhere('id', $search);
                    });
                });

            $quotations = $query->latest()->paginate($perPage, ['*'], 'page', $page);

            return response()->json([
                'data'         => $quotations->items(),
                'current_page' => $quotations->currentPage(),
                'last_page'    => $quotations->lastPage(),
                'total'        => $quotations->total(),
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la récupération des quotations.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission QuotationController::store
     * @permission_desc Créer une quotation
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'code'        => ['required', 'string', 'unique:quotations,code'],
                'taux'        => ['required', 'numeric', 'min:0'],
                'description' => ['nullable', 'string'],
            ]);

            $auth = auth()->user();

            $quotation = Quotation::create([
                'code'        => $validated['code'],
                'taux'        => $validated['taux'],
                'description' => $validated['description'] ?? null,
                'is_active'   => true,
                'created_by'  => $auth?->id,
            ]);

            return response()->json([
                'message' => 'Quotation créée avec succès.',
                'data'    => $quotation,
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la création de la quotation.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission QuotationController::update
     * @permission_desc Modifier une quotation
     */
    public function update(Request $request, $id)
    {
        try {
            $quotation = Quotation::where('id', $id)->first();

            if (!$quotation) {
                return response()->json([
                    'message' => 'Quotation introuvable.',
                ], 404);
            }

            $validated = $request->validate([
                'code'        => [
                    'required',
                    'string',
                    Rule::unique('quotations', 'code')->ignore($quotation->id),
                ],
                'taux'        => ['required', 'numeric', 'min:0'],
                'description' => ['nullable', 'string'],
                'is_active'   => ['nullable', 'boolean'],
            ]);

            $auth = auth()->user();

            $quotation->update([
                'code'        => $validated['code'],
                'taux'        => $validated['taux'],
                'description' => $validated['description'] ?? $quotation->description,
                'is_active'   => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $quotation->is_active,
                'updated_by'  => $auth?->id,
            ]);

            return response()->json([
                'message' => 'Quotation mise à jour avec succès.',
                'data'    => $quotation->fresh(),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la mise à jour de la quotation.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission QuotationController::update_status
     * @permission_desc Activer/Désactiver une quotation
     */
    public function update_status(Request $request, $id)
    {
        try {
            $quotation = Quotation::where('id', $id)->first();

            if (!$quotation) {
                return response()->json([
                    'message' => 'Quotation introuvable.',
                ], 404);
            }

            $validated = $request->validate([
                'is_active' => ['nullable', 'boolean'],
            ]);

            $newStatus = array_key_exists('is_active', $validated)
                ? $request->boolean('is_active')
                : !$quotation->is_active;

            $auth = auth()->user();

            $quotation->update([
                'is_active'  => $newStatus,
                'updated_by' => $auth?->id,
            ]);

            return response()->json([
                'message' => $newStatus
                    ? 'Quotation activée avec succès.'
                    : 'Quotation désactivée avec succès.',
                'data'    => $quotation->fresh(),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la mise à jour du statut de la quotation.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     *
     * @permission QuotationController::getAllCodesAndTaux
     * @permission_desc Afficher le détails d'une quotation
     */
    public function getAllCodesAndTaux()
    {
        try {
            $quotations = Quotation::where('is_active', true)
                ->select('id', 'code', 'taux')
                ->orderBy('code', 'asc')
                ->get();

            return response()->json([
                'quotations' => $quotations,
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Erreur lors de la récupération des quotations.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
