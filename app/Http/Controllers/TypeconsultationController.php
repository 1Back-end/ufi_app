<?php

namespace App\Http\Controllers;

use App\Models\Consultation;
use App\Models\Typeconsultation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * @permission_category Gestion des types consultations
 * @permission_module Paramètres Applicatifs
 */
class TypeconsultationController extends Controller
{

    /**
     * Display a listing of the resource.
     * @permission TypeconsultationController::index
     * @permission_desc Afficher la liste des types consultations
     */
    public function index(Request $request)
    {
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);
        $search = $request->input('search');

        $query = Typeconsultation::with(["creator", "updater"])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%$search%")
                        ->orWhere('description', 'like', "%$search%");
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
     * @permission TypeconsultationController::store
     * @permission_desc Créer un type de consultation
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('typeconsultations', 'name')->whereNull('deleted_at'),
            ],
            'order' => [
                'required',
                'integer',
                'min:0',
                Rule::unique('typeconsultations', 'order')->whereNull('deleted_at'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['created_by'] = $request->user()?->id ?? auth()->id();
        $data['is_active']  = $data['is_active'] ?? true;

        $typeConsultation = Typeconsultation::create($data);

        return response()->json([
            'data'    => $typeConsultation,
            'message' => 'Enregistrement effectué avec succès',
        ], 201);
    }

    /**
     * Display a listing of the resource.
     * @permission TypeconsultationController::update
     * @permission_desc Modifier un type de consultation
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $typeConsultation = Typeconsultation::findOrFail($id);

        $data = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('typeconsultations', 'name')
                    ->ignore($typeConsultation->id)
                    ->whereNull('deleted_at'),
            ],
            'order' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
                Rule::unique('typeconsultations', 'order')
                    ->ignore($typeConsultation->id)
                    ->whereNull('deleted_at'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['updated_by'] = $request->user()?->id ?? auth()->id();

        $typeConsultation->update($data);

        return response()->json([
            'data'    => $typeConsultation->fresh(),
            'message' => 'Mise à jour effectuée avec succès',
        ]);
    }

    /**
     * Display a listing of the resource.
     * @permission TypeconsultationController::updateStatus
     * @permission_desc Activer/Désactiver un type de consultation
     */
    public function updateStatus(Request $request, int|string $id): JsonResponse
    {
        $typeConsultation = Typeconsultation::findOrFail($id);

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $typeConsultation->update([
            'is_active'  => $data['is_active'],
            'updated_by' => $request->user()?->id ?? auth()->id(),
        ]);

        return response()->json([
            'data'    => $typeConsultation->fresh(),
            'message' => 'Statut mis à jour avec succès',
        ]);
    }

}
