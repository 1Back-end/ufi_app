<?php

namespace App\Http\Controllers;

use App\Models\ProductManufacturer;
use App\Models\ProductType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * @permission_category Gestion des fabriants de produits
 * @permission_module Gestion des stocks
 * @permission_module Gestion des prestations
 */
class ProductManufacturerController extends Controller
{
    /**
     * Display a listing of the resource.
     * @permission ProductManufacturerController::index
     * @permission_desc Afficher la liste fabricants de produits
     */
    public function index(Request $request)
    {
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);

        $query = ProductManufacturer::with(['creator', 'updater'])->where('centre_id', $request->header('centre'));

        if ($search = trim($request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $productTypes = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data'         => $productTypes->items(),
            'current_page' => $productTypes->currentPage(),
            'last_page'    => $productTypes->lastPage(),
            'total'        => $productTypes->total(),
        ]);
    }

    /**
     * Display a listing of the resource.
     * @permission ProductManufacturerController::store
     * @permission_desc Créer un fabricant de produits
     */
    public function store(Request $request): JsonResponse
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_manufacturers', 'name')
                    ->where(fn ($query) => $query->where('centre_id', $centreId)->whereNull('deleted_at')),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $validated['name'] = mb_strtoupper(trim($validated['name']), 'UTF-8');
        $validated['is_active'] = $validated['is_active'] ?? true;
        $validated['created_by'] = $auth?->id;
        $validated['centre_id'] = $centreId;

        $manufacturer = ProductManufacturer::create($validated);

        return response()->json([
            'message' => 'Product manufacturer created successfully',
            'data' => $manufacturer,
        ], 201);
    }

    /**
     * Display a listing of the resource.
     * @permission ProductManufacturerController::show
     * @permission_desc Afficher le détail d'un fabricant de produits
     */
    public function show(string $id): JsonResponse
    {
        $manufacturer = ProductManufacturer::with(['creator:id,name', 'updater:id,name'])->find($id);

        if (! $manufacturer) {
            return response()->json([
                'success' => false,
                'message' => 'Fabricant introuvable.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $manufacturer,
        ]);
    }

    /**
     * Display a listing of the resource.
     * @permission ProductManufacturerController::update
     * @permission_desc Modifier un fabricant de produits
     */
    public function update(Request $request, ProductManufacturer $productManufacturer): JsonResponse
    {
        $auth = auth()->user();
        $centreId = $request->header('centre') ?? $productManufacturer->centre_id;

        $validated = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('product_manufacturers', 'name')
                    ->ignore($productManufacturer->id, 'id')
                    ->where(fn ($query) => $query->where('centre_id', $centreId)->whereNull('deleted_at')),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('name', $validated)) {
            $validated['name'] = mb_strtoupper(trim($validated['name']), 'UTF-8');
        }

        $validated['updated_by'] = $auth?->id;

        if ($request->hasHeader('centre')) {
            $validated['centre_id'] = $centreId;
        }

        $productManufacturer->update($validated);
        $productManufacturer->load(['creator', 'updater']);

        return response()->json([
            'message' => 'Product manufacturer updated successfully',
            'data' => $productManufacturer,
        ]);
    }

    /**
     * Display a listing of the resource.
     * @permission ProductManufacturerController::updateStatus
     * @permission_desc Activer/Désactiver un fabricant de produits
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $auth = auth()->user();

        $request->validate([
            'is_active' => 'required|boolean',
        ], [
            'is_active.required' => 'Le statut est obligatoire.',
        ]);

        $manufacturer = ProductManufacturer::find($id);

        if (! $manufacturer) {
            return response()->json([
                'success' => false,
                'message' => 'Fabricant introuvable.',
            ], 404);
        }

        $manufacturer->is_active = $request->boolean('is_active');
        $manufacturer->updated_by = $auth?->id;
        $manufacturer->save();

        return response()->json([
            'success' => true,
            'message' => 'Statut modifié avec succès.',
            'data' => $manufacturer,
        ]);
    }
}
