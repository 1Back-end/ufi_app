<?php

namespace App\Http\Controllers;

use App\Enums\SessionCaisseStatus;
use App\Models\Caisse;
use App\Models\Centre;
use App\Models\MouvementCaisse;
use App\Models\Prestation;
use App\Models\SessionCaisse;
use App\Models\SessionElement;
use App\Models\TransfertFonds;
use App\Models\TransfertFondsTampon;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
/**
 * @permission_category Gestion des caisses
 * @permission_module Gestion des prestations
 * @permission_module Gestion des caisses
 */
class CaisseController extends Controller
{
    public function changeSecretCode(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'old_secret_code' => 'required|string',
            'new_secret_code' => 'required|string|min:4|confirmed',
        ]);

        $caisse = \App\Models\Caisse::where('user_id', $user->id)->where('is_active', true)->firstOrFail();

        if ($caisse->is_default_secret_code) {
            return response()->json([
                'message' => __('Le code secret a déjà été personnalisé.')
            ], Response::HTTP_FORBIDDEN);
        }

        $hasSession = SessionCaisse::where('caisse_id', $caisse->id)->exists();
        if ($hasSession) {
            return response()->json([
                'message' => __('Impossible de modifier le code secret : une session caisse existe déjà.')
            ], Response::HTTP_FORBIDDEN);
        }

        if (!Hash::check($request->old_secret_code, $caisse->secret_code)) {
            return response()->json([
                'message' => __('Ancien code secret incorrect.')
            ], Response::HTTP_UNAUTHORIZED);
        }

        $caisse->update([
            'secret_code' => Hash::make($request->new_secret_code),
            'is_default_secret_code' => true,
            'updated_by' => $user->id,
        ]);

        return response()->json([
            'message' => __('Code secret modifié avec succès.')
        ]);
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::store
     * @permission_desc Créer d'une caisse
     */
    public function store(Request $request)
    {
        $auth = auth()->user();

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:caisses',
            'is_active'   => 'nullable|boolean',
            'description' => 'nullable|string|max:255',
            'user_id'     => 'required|exists:users,id',
            'type_caisse' => 'nullable|string|max:255',
            'centre_id'   => 'required|exists:centres,id',
            'is_primary'  => 'nullable|boolean',
            'secret_code' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => __('Données invalides'),
                'errors'  => $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }


        $existingCaisse = Caisse::where('user_id', $request->user_id)
            ->where('centre_id', $request->centre_id)
            ->first();

        if ($existingCaisse) {
            return response()->json([
                'message' => __(
                    "Cet utilisateur possède déjà une caisse dans ce centre : {$existingCaisse->name}."
                )
            ], Response::HTTP_FORBIDDEN);
        }

        if ($request->is_primary) {
            $primaryExists = Caisse::where('centre_id', $request->centre_id)
                ->where('is_primary', true)
                ->exists();

            if ($primaryExists) {
                return response()->json([
                    'message' => __("Une caisse principale existe déjà dans ce centre.")
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $caisse = Caisse::create([
            'name'        => $request->name,
            'description' => $request->description,
            'is_active'   => $request->is_active ?? true,
            'is_primary'  => $request->is_primary ?? false,
            'user_id'     => $request->user_id,
            'centre_id'   => $request->centre_id,
            'type_caisse' => $request->type_caisse,
            'secret_code' => Hash::make($request->secret_code),
            'created_by'  => $auth->id,
            'updated_by'  => $auth->id,
        ]);

        return response()->json([
            'message' => __('Caisse créée avec succès'),
            'data'    => $caisse
        ], Response::HTTP_CREATED);
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::update
     * @permission_desc Modifier une caisse
     */
    public function update(Request $request, string $id)
    {
        $auth = auth()->user();

        $caisse = Caisse::where('id', $id)->firstOrFail();

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:caisses,name,' . $caisse->id,
            'is_active'   => 'nullable|boolean',
            'description' => 'nullable|string|max:255',
            'user_id'     => 'required|exists:users,id',
            'type_caisse' => 'nullable|string|max:255',
            'centre_id'   => 'required|exists:centres,id',
            'is_primary'  => 'nullable|boolean',
            'secret_code' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => __('Données invalides'),
                'errors'  => $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }


        $existingCaisse = Caisse::where('user_id', $request->user_id)
            ->where('centre_id', $request->centre_id)
            ->where('id', '!=', $id)
            ->first();

        if ($existingCaisse) {
            return response()->json([
                'message' => __(
                    "Cet utilisateur possède déjà une caisse dans ce centre : {$existingCaisse->name}."
                )
            ], Response::HTTP_FORBIDDEN);
        }

        if ($request->is_primary) {
            $primaryExists = Caisse::where('centre_id', $request->centre_id)
                ->where('is_primary', true)
                ->where('id', '!=', $id)
                ->exists();

            if ($primaryExists) {
                return response()->json([
                    'message' => __("Une caisse principale existe déjà dans ce centre.")
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $caisse->update([
            'name'        => $request->name,
            'description' => $request->description,
            'is_active'   => $request->is_active ?? $caisse->is_active,
            'is_primary'  => $request->is_primary ?? $caisse->is_primary,
            'user_id'     => $request->user_id,
            'centre_id'   => $request->centre_id,
            'type_caisse' => $request->type_caisse,
            'secret_code' => Hash::make($request->secret_code),
            'updated_by'  => $auth->id,
        ]);

        return response()->json([
            'message' => __('Caisse mise à jour avec succès'),
            'data'    => $caisse
        ], Response::HTTP_OK);
    }



    /**
     * @return JsonResponse
     *
     * @permission CaisseController::updateStatus
     * @permission_desc Activer/Désactiver une caisse
     */
    public function updateStatus(Request $request, $id)
    {
        $auth     = auth()->user();
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => __("Vous devez vous connecter à un centre !")
            ], Response::HTTP_UNAUTHORIZED);
        }


        $caisse = Caisse::where('id', $id)
            ->where('centre_id', $centreId)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => __('Caisse introuvable')
            ], Response::HTTP_NOT_FOUND);
        }

        $caisse->update([
            'is_active'  => ! $caisse->is_active,
            'updated_by' => $auth->id,
        ]);

        return response()->json([
            'message' => $caisse->is_active
                ? __('Caisse activée avec succès')
                : __('Caisse désactivée avec succès'),
            'data' => [
                'id'        => $caisse->id,
                'is_active' => $caisse->is_active,
            ]
        ], Response::HTTP_OK);
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::show
     * @permission_desc Afficher les détails d'une caisse
     */
    public function show(Request $request, $id)
    {
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => __("Vous devez vous connecter à un centre !")
            ], Response::HTTP_UNAUTHORIZED);
        }

        // 🔎 Recherche de la caisse du centre
        $caisse = Caisse::with(['creator', 'updater','centre','user'])
            ->where('id', $id)
            ->where('centre_id', $centreId)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => __('Caisse introuvable')
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'message' => __('Caisse récupérée avec succès'),
            'data'    => $caisse
        ], Response::HTTP_OK);
    }



    /**
     * @return JsonResponse
     *
     * @permission CaisseController::destroy
     * @permission_desc Supprimer une caisse
     */
    public function destroy(Request $request, $id)
    {
        $auth     = auth()->user();
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => __("Vous devez vous connecter à un centre !")
            ], Response::HTTP_UNAUTHORIZED);
        }

        $caisse = Caisse::where('id', $id)
            ->where('centre_id', $centreId)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => __('Caisse introuvable')
            ], Response::HTTP_NOT_FOUND);
        }

        $caisse->update([
            'is_active'  => false,
            'updated_by' => $auth->id,
        ]);

        return response()->json([
            'message' => __('Caisse désactivée avec succès')
        ], Response::HTTP_OK);
    }


    /**
     * Display a listing of the resource.
     * @permission CaisseController::index
     * @permission_desc Afficher la liste des caisses
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);
        $centreId = $request->header('centre');

        $query = Caisse::with(['creator', 'updater', 'centre','user'])
            ->where('centre_id', $centreId);


        if ($user->can('view_all_caisses')) {
        } elseif ($user->can('view_my_caisses')) {
            $query->where('user_id', $user->id);
        } else {
            return response()->json([
                'status' => 'error',
                'message' => 'Vous n\'avez pas la permission de consulter les caisses.'
            ], 403);
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('solde_caisse', 'like', "%{$search}%");
            });
        }

        $data = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data'         => $data->items(),
            'current_page' => $data->currentPage(),
            'last_page'    => $data->lastPage(),
            'total'        => $data->total(),
        ]);
    }


    public function forgot_secret_code_for_my_caisses(Request $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        // 1️⃣ Valider le mot de passe du compte
        $request->validate([
            'password' => 'required|string',
        ]);

        $caisse = Caisse::where('centre_id', $centreId)->where('user_id', $auth->id)->latest()->first();

        if (!$caisse) {
            return response()->json([
                'status' => 'error',
                'message' => 'Aucune caisse trouvée pour ce centre.'
            ], 404);
        }

        if (!Hash::check($request->password, $auth->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Mot de passe incorrect.'
            ], 422);
        }

        \DB::beginTransaction();
        try {
            $caisse->secret_code = \Hash::make($request->password);
            $caisse->is_default_secret_code = false;

            if ($caisse->position === 'open') {
                $caisse->position = 'close';
            }

            $caisse->save();

            $session = SessionCaisse::where('caisse_id', $caisse->id)->where('etat', 'OUVERT')->latest()->first();

            if ($session) {
                $session->etat = 'FERMEE';
                $session->fermeture_ts = now();
                $session->save();
            }

            \DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Le code secret a été réinitialisé et la caisse / session fermée si nécessaire.'
            ]);
        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('Erreur réinitialisation code secret caisse', [
                'user_id' => $auth->id,
                'centre_id' => $centreId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Une erreur est survenue, réessayer plus tard.'
            ], 500);
        }
    }


    public function getConsolidationCaisse(Request $request)
    {
        $perPage  = $request->input('limit', 25);
        $page     = $request->input('page', 1);
        $centreId = $request->header('centre');

        $query = Caisse::with([
            'creator',
            'updater',
            'centre',
            'user',
        ])->where('centre_id', $centreId)
            ->where('type_caisse', 'consolidation_caisse');

        // 🔍 Recherche
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('solde_caisse', 'like', "%{$search}%");
            });
        }

        $data = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data'         => $data->items(),
            'current_page' => $data->currentPage(),
            'last_page'    => $data->lastPage(),
            'total'        => $data->total(),
        ]);
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::getBigCaisse
     * @permission_desc Afficher la liste des grandes caisses
     */
    public function getBigCaisse(Request $request)
    {
        $perPage  = $request->input('limit', 25);
        $page     = $request->input('page', 1);
        $centreId = $request->header('centre');

        $query = Caisse::with([
            'creator',
            'updater',
            'centre',
            'user',
        ])->where('centre_id', $centreId)
            ->where('type_caisse', 'small_caisse');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('solde_caisse', 'like', "%{$search}%");
            });
        }

        $data = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data'         => $data->items(),
            'current_page' => $data->currentPage(),
            'last_page'    => $data->lastPage(),
            'total'        => $data->total(),
        ]);
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::getBigCaisseByCentreForMiniTransaction
     * @permission_desc Afficher la liste des caisses de types Consolidations
     */
    public function getBigCaisseByCentreForMiniTransaction(Request $request)
    {
        $perPage  = $request->input('limit', 25);
        $page     = $request->input('page', 1);
        $centreId = $request->header('centre');

        $query = Caisse::with([
            'creator',
            'updater',
            'centre',
            'user',
        ])->where('centre_id', $centreId)
            ->where('type_caisse', 'consolidation_caisse');

        // 🔍 Recherche
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('solde_caisse', 'like', "%{$search}%");
            });
        }

        $data = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data'         => $data->items(),
            'current_page' => $data->currentPage(),
            'last_page'    => $data->lastPage(),
            'total'        => $data->total(),
        ]);
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::getBigCaisseByCentre
     * @permission_desc Afficher la liste des grandes caisses par centre
     */
    public function getBigCaisseByCentre(Request $request)
    {
        $perPage  = $request->input('limit', 25);
        $page     = $request->input('page', 1);

        $query = Caisse::with([
            'creator',
            'updater',
            'centre',
            'user',
        ])->where('type_caisse', 'consolidation_caisse');

        // 🔍 Recherche
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('solde_caisse', 'like', "%{$search}%");
            });
        }

        $data = $query->latest()->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data'         => $data->items(),
            'current_page' => $data->currentPage(),
            'last_page'    => $data->lastPage(),
            'total'        => $data->total(),
        ]);
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::updatePosition
     * @permission_desc Changer la position des caisses(Ouvrir , Mettre en pause,Fermée)
     */
    public function updatePosition(Request $request, $id)
    {
        $auth = auth()->user();

        $centreId = $request->input('centre_id') ?? $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'centre_id manquant'
            ], Response::HTTP_BAD_REQUEST);
        }

        $request->validate([
            'position' => 'required|in:open,close,in_pause'
        ]);

        $caisse = Caisse::find($id);
        if (!$caisse) {
            return response()->json([
                'message' => 'Caisse introuvable'
            ], Response::HTTP_NOT_FOUND);
        }

        DB::beginTransaction();

        try {
            $newPosition = $request->position;
            $today = now()->toDateString();
            $alertMessage = null;

            $session = SessionCaisse::where('user_id', $caisse->user_id)
                ->where('caisse_id', $caisse->id)
                ->where('centre_id', $centreId)
                ->whereDate('ouverture_ts', $today)
                ->whereIn('etat', ['OUVERTE', 'EN_PAUSE'])
                ->latest('ouverture_ts')
                ->first();

            if ($newPosition === 'open') {

                if ($session) {
                    if ($session->etat === 'EN_PAUSE') {
                        $session->update([
                            'etat'       => 'OUVERTE',
                            'pause_ts'   => null,
                            'updated_by' => $auth->id,
                        ]);
                    } else {
                        return response()->json([
                            'message' => "Une session est déjà ouverte aujourd'hui."
                        ], Response::HTTP_FORBIDDEN);
                    }
                } else {

                    $lastSession = SessionCaisse::where('caisse_id', $caisse->id)
                        ->where('user_id', $caisse->user_id)
                        ->where('centre_id', $centreId)
                        ->where('etat', 'FERMEE')
                        ->latest('fermeture_ts')
                        ->first();

                    $fondsOuverture = ($lastSession?->current_sold ?? 0) + ($caisse->small_change ?? 0);
                    $fondsWithoutSold = $lastSession?->current_sold ?? 0;

                    if ($fondsOuverture > 0) {
                        $alertMessage = "Solde reporté : "
                            . number_format($fondsOuverture, 0, ',', ' ') . " FCFA";
                    }

                    $session = SessionCaisse::create([
                        'caisse_id'       => $caisse->id,
                        'user_id'         => $caisse->user_id,
                        'centre_id'       => $centreId,
                        'ouverture_ts'    => now(),
                        'fonds_ouverture' => $fondsOuverture,
                        'solde'           => $fondsOuverture,
                        'etat'            => 'OUVERTE',
                        'created_by'      => $auth->id,
                        'updated_by'      => $auth->id,
                        'sold_without_small_change' => $fondsWithoutSold
                    ]);
                }
            }

            if ($newPosition === 'in_pause') {
                if (!$session) {
                    return response()->json([
                        'message' => 'Aucune session trouvée.'
                    ], 404);
                }

                if ($session->etat === 'EN_PAUSE') {
                    return response()->json([
                        'message' => 'La session est déjà en pause.'
                    ], 400);
                }

                if ($session->etat !== 'OUVERTE') {
                    return response()->json([
                        'message' => 'Impossible de mettre en pause une session non ouverte.'
                    ], 400);
                }

                $fondsWithoutSold = $lastSession?->current_sold ?? 0;
                $session->update([
                    'etat'           => 'EN_PAUSE',
                    'pause_ts'       => now(),
                    'sold_without_small_change' => $fondsWithoutSold,
                    'fonds_en_pause' => ($session->fonds_ouverture ?? 0) + ($session->current_sold ?? 0) + ($session->small_change ?? 0),
                    'updated_by'     => $auth->id,
                ]);
            }

            if ($newPosition === 'close') {
                if (!$session) {
                    return response()->json([
                        'message' => 'Aucune session à fermer.'
                    ], Response::HTTP_NOT_FOUND);
                }
                $total = ($session->fonds_ouverture ?? 0) + ($session->current_sold ?? 0) + ($session->small_change ?? 0);
                $session->update([
                    'fermeture_ts'              => now(),
                    'etat'                      => 'FERMEE',
                    'fonds_fermeture'           => $total,
                    'fonds_fermeture_exactly'   => $total,
                    'sold_without_small_change' => $fondsWithoutSold,
                    'solde'                     => $total,
                    'updated_by'                => $auth->id,
                ]);
            }

            $caisse->update([
                'position'   => $newPosition,
                'updated_by' => $auth->id
            ]);

            DB::commit();

            return response()->json([
                'message'     => "Caisse en position '{$newPosition}'",
                'session_id'  => $session?->id,
                'alert'       => $alertMessage
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Erreur serveur',
                'error'   => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::myCaisseStatus
     * @permission_desc Etat de la caisse
     */
    public function myCaisseStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        $centreId = $request->header('centre');

        $caisse = Caisse::where('user_id', $user->id)
            ->where('centre_id', $centreId)
            ->where('is_active', true)
            ->first();

        if (!$caisse) {
            return response()->json([
                'status'  => 'not_found',
                'message' => 'Aucune caisse assignée à cet utilisateur pour ce centre.'
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => [
                'caisse_id'    => $caisse->id,
                'name'         => $caisse->name,
                'is_active'    => $caisse->is_active,
                'is_primary'   => $caisse->is_primary,
                'type_caisse'  => $caisse->type_caisse,
                'status'       => $caisse->position,
                'centre_id'    => $caisse->centre_id,
            ]
        ], 200);
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::pauseMyCaisse
     * @permission_desc Mettre la caisse en pause
     */
    public function pauseMyCaisse(Request $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        $caisse = Caisse::where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->where('position', 'open')
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => 'Aucune caisse ouverte à mettre en pause.'
            ], 404);
        }

        $request->merge([
            'position' => 'in_pause',
            'centre_id' => $centreId
        ]);

        return $this->updatePosition($request, $caisse->id);
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::OpenMyCaisse
     * @permission_desc Réouvrir la caisse
     */
    public function OpenMyCaisse(Request $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        $request->validate([
            'secret_code' => ['required', 'string'],
        ], [
            'secret_code.required' => "Le code secret est obligatoire",
            'secret_code.string' => "Le code secret doit être une chaîne de caractères",
        ]);

        $caisse = Caisse::where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->where('is_active', true)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => 'Aucune caisse active trouvée pour cet utilisateur dans ce centre.'
            ], Response::HTTP_FORBIDDEN);
        }

        if (!$caisse->can_start_session || $caisse->session_control_status === 'blocked') {
            return response()->json([
                'status' => 'error',
                'message' => "Ouverture de caisse bloquée par l'administration. Veuillez contacter le super administrateur."
            ], 403);
        }
        $lastClosedSession = SessionCaisse::where('caisse_id', $caisse->id)
            ->where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->whereNotNull('fermeture_ts')
            ->latest('fermeture_ts')
            ->first();

        if ($lastClosedSession && ($lastClosedSession->solde > 0 || $lastClosedSession->current_sold > 0)) {
            return response()->json([
                'message' => "Votre session précédente comporte un solde en cours positif. Veuillez contacter l'administrateur pour procéder à la régularisation avant toute nouvelle ouverture de caisse."
            ], Response::HTTP_FORBIDDEN);
        }

        if (!$caisse->is_default_secret_code) {
            return response()->json([
                'message' => 'Vous devez d’abord changer le code secret avant d’ouvrir la caisse.'
            ], Response::HTTP_FORBIDDEN);
        }

        if (!Hash::check($request->secret_code, $caisse->secret_code)) {
            return response()->json([
                'message' => 'Code secret incorrect.'
            ], Response::HTTP_UNAUTHORIZED);
        }

        $session = SessionCaisse::where('caisse_id', $caisse->id)
            ->where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->whereNull('fermeture_ts')
            ->first();

        if ($session) {
            if ($session->etat === 'EN_PAUSE') {
                $session->update([
                    'etat' => 'OUVERTE',
                    'updated_by' => $auth->id
                ]);
            }
            $caisse->update([
                'position' => 'open'
            ]);

            return response()->json([
                'message' => 'Caisse réouverte avec succès pour ce centre.',
                'session' => $session
            ], Response::HTTP_OK);
        }

        $request->merge(['position' => 'open', 'centre_id' => $centreId]);
        return $this->updatePosition($request, $caisse->id);
    }

    /**
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     *
     * @permission CaisseController::regularizeCaisse
     * @permission_desc Régulariser le solde d'une caisse bloquée par un administrateur ou suite à un reliquat
     */
    public function regularizeCaisse(Request $request, $id)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        $request->validate([
            'secret_code' => ['required', 'string'],
        ], [
            'secret_code.required' => "Le code secret est obligatoire",
            'secret_code.string' => "Le code secret doit être une chaîne de caractères",
        ]);

        $caisse = Caisse::find($id);

        if (!$caisse) {
            return response()->json([
                'message' => 'Caisse introuvable.'
            ], Response::HTTP_NOT_FOUND);
        }

        if (!Hash::check($request->secret_code, $caisse->secret_code)) {
            return response()->json([
                'message' => 'Code secret incorrect.'
            ], Response::HTTP_UNAUTHORIZED);
        }

        DB::beginTransaction();

        try {
            $today = now()->toDateString();

            SessionCaisse::where('caisse_id', $caisse->id)
                ->where('centre_id', $centreId)
                ->whereNotNull('fermeture_ts')
                ->whereDate('fermeture_ts', '<', $today)
                ->update([
                    'solde'                     => 0,
                    'current_sold'              => 0,
                    'fonds_fermeture'           => 0,
                    'fonds_fermeture_exactly'   => 0,
                    'sold_without_small_change' => 0,
                    'updated_by'                => $auth->id,
                ]);

            $caisse->update([
                'session_control_status' => 'active',
                'updated_by'             => $auth->id
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Toutes les sessions antérieures ont été régularisées et remises à zéro avec succès.',
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Erreur lors de la régularisation de la caisse',
                'error'   => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }


    public function CloseMyCaisse(Request $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        $request->validate([
            'secret_code' => ['required', 'string'],
        ], [
            'secret_code.required' => "Le code secret est obligatoire",
            'secret_code.string' => "Le code secret doit être une chaîne de caractères",
        ]);

        $caisse = Caisse::where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->where('is_active', true)
            ->first();

        if (!$caisse) {
            return response()->json([
                'message' => 'Aucune caisse active trouvée pour cet utilisateur dans ce centre.'
            ], Response::HTTP_FORBIDDEN);
        }

        if ($caisse->position === 'close') {
            return response()->json([
                'message' => 'La caisse est déjà fermée pour ce centre.'
            ], Response::HTTP_OK);
        }

        if (!Hash::check($request->secret_code, $caisse->secret_code)) {
            return response()->json([
                'message' => 'Code secret incorrect.'
            ], Response::HTTP_UNAUTHORIZED);
        }

        $session = SessionCaisse::where('caisse_id', $caisse->id)
            ->where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->whereNull('fermeture_ts')
            ->first();

        if (!$session) {
            return response()->json([
                'message' => 'Aucune session ouverte trouvée pour cette caisse dans ce centre.'
            ], Response::HTTP_FORBIDDEN);
        }

        if (round((float) $session->solde, 2) != 0) {
            return response()->json([
                'message' => "Impossible de fermer la caisse : le solde est de {$session->solde}, il doit être exactement de 0. Veuillez régulariser l'écart."
            ], Response::HTTP_FORBIDDEN);
        }

        DB::beginTransaction();
        try {
            $caisse->update([
                'position'   => 'close',
                'updated_by' => $auth->id
            ]);

            $session->update([
                'etat'        => 'FERMEE',
                'fermeture_ts'=> now(),
                'updated_by'  => $auth->id
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Caisse fermée avec succès pour ce centre.',
                'session' => $session
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Erreur serveur lors de la fermeture de la caisse.',
                'error'   => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::initTransfer
     * @permission_desc Transférer les fonds de la caisse
     */
    public function initTransfer(Request $request)
    {
        $auth = auth()->user();
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Vous devez spécifier un centre pour effectuer le transfert.'
            ], 403);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (!Hash::check($validated['password'], $auth->password)) {
            return response()->json([
                'message' => 'Mot de passe incorrect.'
            ], 401);
        }

        $session = SessionCaisse::where('user_id', $auth->id)
            ->where('centre_id', $centreId)
            ->whereNull('fermeture_ts')
            ->where('etat', SessionCaisseStatus::OUVERTE->value)
            ->first();

        if (!$session) {
            return response()->json([
                'message' => 'Aucune session de caisse active dans ce centre.'
            ], 403);
        }

        $caisseReception = Caisse::where('centre_id', $centreId)
            ->where('is_primary', true)
            ->where('is_active', true)
            ->first();

        if (!$caisseReception) {
            return response()->json([
                'message' => 'Aucune caisse principale active configurée pour ce centre.'
            ], 404);
        }

        if ((int) $session->caisse_id === (int) $caisseReception->id) {
            return response()->json([
                'message' => 'La session ouverte correspond déjà à la caisse principale du centre.'
            ], 400);
        }

        $caisseDepart = Caisse::findOrFail($session->caisse_id);

        $cash = (int) ($session->current_sold ?? 0);
        $account = (int) ($session->amount_account ?? 0);
        $totalSession = $cash + $account;

        if ($totalSession <= 0) {
            return response()->json([
                'message' => 'Aucun montant à transférer dans cette session.'
            ], 400);
        }

        DB::beginTransaction();
        try {
            $transfert = TransfertFondsTampon::create([
                'caisse_depart_id' => $session->caisse_id,
                'caisse_reception_id' => $caisseReception->id,
                'montant_send' => $totalSession,
                'amount_account' => $account,
                'status' => 'pending',
                'type' => 'debit',
                'send_by' => $auth->id,
                'session_id' => $session->id,
                'centre_id' => $centreId,
                'created_by' => $auth->id,
            ]);

            $session->update([
                'etat' => SessionCaisseStatus::FERMEE->value,
                'fermeture_ts' => now(),
                'fonds_fermeture' => $totalSession,
                'fonds_fermeture_exactly' => $totalSession,
                'current_sold' => 0,
                'solde' => 0,
                'sold_without_small_change' => 0,
                'amount_account' => 0,
                'updated_by' => $auth->id,
            ]);

            $caisseDepart->update([
                'position' => 'close',
            ]);

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            return response()->json([
                'message' => "Erreur lors de l'initialisation du transfert : " . $th->getMessage()
            ], 400);
        }

        return response()->json([
            'message' => 'Transfert initié avec succès. La session est clôturée.',
            'transfert' => $transfert,
            'montant_total' => $totalSession
        ], 201);
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::validateTransfer
     * @permission_desc Valider le transfert les fonds de la caisse
     */
    public function validateTransfer(Request $request)
    {
        $auth = auth()->user();

        $request->validate([
            'password' => 'required|string',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer'
        ]);

        if (!Hash::check($request->password, $auth->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Mot de passe incorrect.'
            ], 422);
        }

        DB::beginTransaction();

        try {
            $transferts = TransfertFondsTampon::whereIn('id', $request->ids)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            if ($transferts->count() !== count($request->ids)) {
                throw new \Exception("Certains transferts sont introuvables ou déjà traités.");
            }

            foreach ($request->ids as $id) {
                $transfert = $transferts->firstWhere('id', $id);

                if (!$transfert) {
                    throw new \Exception("Transfert ID {$id} introuvable.");
                }

                $session = SessionCaisse::find($transfert->session_id);
                if (!$session) {
                    throw new \Exception("Session introuvable pour le transfert {$transfert->code}");
                }

                if ((float) $session->fonds_fermeture_exactly < (float) $transfert->montant_send) {
                    throw new \Exception("Solde insuffisant dans la session pour le transfert {$transfert->code}");
                }

                $caisseReception = Caisse::find($transfert->caisse_reception_id);
                if (!$caisseReception) {
                    throw new \Exception("Caisse de réception introuvable pour le transfert {$transfert->code}");
                }
            }

            foreach ($transferts as $transfert) {
                $session = SessionCaisse::find($transfert->session_id);
                $caisseReception = Caisse::find($transfert->caisse_reception_id);
                $caisseDepart = Caisse::find($transfert->caisse_depart_id);

                $caisseReception->increment('solde_caisse', $transfert->montant_send);

                if (!empty($transfert->small_change) && $transfert->small_change > 0) {
                    $caisseDepart->decrement('small_change', $transfert->small_change);
                }

                $transfert->update([
                    'status' => 'validated',
                    'validated_by' => $auth->id,
                    'validated_at' => now(),
                    'session_id' => $session->id,
                    'updated_by' => $auth->id,
                ]);

                TransfertFonds::create([
                    'caisse_depart_id' => $transfert->caisse_depart_id,
                    'caisse_reception_id' => $transfert->caisse_reception_id,
                    'montant_send' => $transfert->montant_send,
                    'status' => 'validated',
                    'type' => 'debit',
                    'send_by' => $transfert->send_by,
                    'validated_by' => $auth->id,
                    'centre_id' => $transfert->centre_id,
                    'created_by' => $auth->id,
                    'updated_by' => $auth->id,
                ]);

                MouvementCaisse::create([
                    'type' => 'transfert',
                    'caisse_depart_id' => $transfert->caisse_depart_id,
                    'caisse_arrivee_id' => $transfert->caisse_reception_id,
                    'montant' => $transfert->montant_send,
                    'description' => "Validation groupée: {$transfert->code}",
                    'status' => 'validated',
                    'created_by' => $auth->id,
                    'updated_by' => $auth->id,
                    'centre_id' => $transfert->centre_id,
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => count($transferts) . " transfert(s) validé(s) avec succès"
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::revalidateTransfer
     * @permission_desc Revalider le transfert les fonds de la caisse
     */
    public function revalidateTransfer(Request $request)
    {
        $auth = auth()->user();

        $request->validate([
            'reason' => 'required|string',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer'
        ]);

        DB::beginTransaction();

        try {
            $transferts = TransfertFondsTampon::whereIn('id', $request->ids)
                ->where('status', 'cancelled')
                ->lockForUpdate()
                ->get();

            if ($transferts->count() !== count($request->ids)) {
                throw new \Exception("Certains transferts ne sont pas annulés ou sont introuvables.");
            }

            foreach ($request->ids as $id) {
                $transfert = $transferts->firstWhere('id', $id);

                if (!$transfert) {
                    throw new \Exception("Transfert ID {$id} introuvable.");
                }

                $session = SessionCaisse::find($transfert->session_id);
                if (!$session) {
                    throw new \Exception("Session introuvable pour le transfert {$transfert->code}");
                }

                if ((float) $session->fonds_fermeture_exactly < (float) $transfert->montant_send) {
                    throw new \Exception("Solde insuffisant dans la session pour le transfert {$transfert->code}");
                }

                $caisseReception = Caisse::find($transfert->caisse_reception_id);
                if (!$caisseReception) {
                    throw new \Exception("Caisse de réception introuvable pour le transfert {$transfert->code}");
                }
            }

            foreach ($transferts as $transfert) {
                $caisseReception = Caisse::find($transfert->caisse_reception_id);
                $caisseReception->increment('solde_caisse', $transfert->montant_send);

                $transfert->update([
                    'status'       => 'validated',
                    'validated_by' => $auth->id,
                    'validated_at' => now(),
                    'reason'       => 'Revalidé : ' . $request->reason,
                    'rejected_by'  => null,
                    'rejected_at'  => null,
                    'updated_by'   => $auth->id,
                ]);

                TransfertFonds::create([
                    'caisse_depart_id'    => $transfert->caisse_depart_id,
                    'caisse_reception_id' => $transfert->caisse_reception_id,
                    'montant_send'        => $transfert->montant_send,
                    'status'              => 'validated',
                    'type'                => 'debit',
                    'send_by'             => $transfert->send_by,
                    'validated_by'        => $auth->id,
                    'centre_id'           => $transfert->centre_id,
                    'created_by'          => $auth->id,
                ]);

                MouvementCaisse::create([
                    'type'              => 'transfert',
                    'caisse_depart_id'  => $transfert->caisse_depart_id,
                    'caisse_arrivee_id' => $transfert->caisse_reception_id,
                    'montant'           => $transfert->montant_send,
                    'description'       => "Revalidation après rejet: {$transfert->code}. Motif: {$request->reason}",
                    'status'            => 'validated',
                    'created_by'        => $auth->id,
                    'updated_by'        => $auth->id,
                    'centre_id'         => $transfert->centre_id,
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => count($transferts) . " transfert(s) revalidé(s) avec succès"
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::rejectTransfer
     * @permission_desc Rejetter le transfert les fonds de la caisse
     */
    public function rejectTransfer(Request $request)
    {
        $auth = auth()->user();

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:transfert_fonds_tampons,id'],
        ]);

        DB::beginTransaction();

        try {
            $transferts = TransfertFondsTampon::whereIn('id', $request->ids)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            if ($transferts->count() !== count($request->ids)) {
                throw new \Exception("Certains transferts sont introuvables ou ne sont plus en attente.");
            }

            $results = [];

            foreach ($transferts as $transfert) {
                $transfert->update([
                    'status'       => 'rejected',
                    'reason'       => $request->reason,
                    'rejected_by'  => $auth->id,
                    'rejected_at'  => now(),
                    'updated_by'   => $auth->id,
                ]);

                $results[] = [
                    'id' => $transfert->id,
                    'code' => $transfert->code,
                    'status' => 'rejected'
                ];
            }

            DB::commit();

            return response()->json([
                'message' => count($transferts) . " transfert(s) rejeté(s) avec succès",
                'results' => $results
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::cancelTransfer
     * @permission_desc Annuler des transferts de caisses
     */
    public function cancelTransfer(Request $request)
    {
        $auth = auth()->user();

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:transfert_fonds_tampons,id'],
        ]);

        DB::beginTransaction();

        try {
            $transferts = TransfertFondsTampon::whereIn('id', $validated['ids'])
                ->where('status', 'pending')
                ->where('cancelled', false)
                ->lockForUpdate()
                ->get();

            if ($transferts->count() !== count($validated['ids'])) {
                throw new \Exception("Certains transferts sont introuvables, déjà annulés ou ne sont plus en attente.");
            }

            $results = [];

            foreach ($transferts as $transfert) {
                $transfert->update([
                    'status'              => 'cancelled',
                    'cancelled'           => true,
                    'cancelled_at'        => now(),
                    'cancelled_by'        => $auth->id,
                    'cancellation_reason' => $validated['reason'],
                    'updated_by'          => $auth->id,
                ]);

                if ($transfert->session_id) {
                    $session = SessionCaisse::where('id', $transfert->session_id)
                        ->lockForUpdate()
                        ->first();

                    if ($session) {
                        $montantTotal = (int) ($transfert->montant_send ?? 0);
                        $accountAmount = (int) ($transfert->amount_account ?? 0);
                        $cashAmount = max(0, $montantTotal - $accountAmount);

                        $session->update([
                            'etat'           => SessionCaisseStatus::OUVERTE->value,
                            'fermeture_ts'   => null,
                            'current_sold'   => (int) ($session->current_sold ?? 0) + $cashAmount,
                            'amount_account' => (int) ($session->amount_account ?? 0) + $accountAmount,
                            'solde'          => (int) ($session->solde ?? 0) + $cashAmount,
                            'fonds_fermeture'          => 0,
                            'fonds_fermeture_exactly'          => 0,
                            'updated_by'     => $auth->id,
                        ]);
                    }
                }

                if ($transfert->caisse_depart_id) {
                    Caisse::where('id', $transfert->caisse_depart_id)
                        ->lockForUpdate()
                        ->update([
                            'position' => 'open',
                        ]);
                }

                $results[] = [
                    'id'     => $transfert->id,
                    'code'   => $transfert->code,
                    'status' => 'cancelled',
                ];
            }

            DB::commit();

            return response()->json([
                'message' => count($transferts) . " transfert(s) annulé(s) avec succès.",
                'results' => $results,
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 400);
        }
    }



    public function change_secret_code(Request $request)
    {
        $user = $request->user();
        $centreId = $request->header('centre');

        $request->validate([
            'old_secret_code' => ['required', 'string'],
            'new_secret_code' => ['required', 'string'],
        ], [
            'old_secret_code.required' => "L'ancien code secret est obligatoire",
            'new_secret_code.required' => "Le nouveau code secret est obligatoire",
        ]);

        $caisse = Caisse::where('user_id', $user->id)
            ->where('centre_id', $centreId)
            ->where('is_active', true)
            ->first();

        if (!$caisse) {
            return response()->json([
                'status'  => 'not_found',
                'message' => 'Aucune caisse assignée à cet utilisateur pour ce centre.'
            ], 404);
        }


        if (!Hash::check($request->old_secret_code, $caisse->secret_code)) {
            return response()->json([
                'message' => __('Ancien code secret incorrect.')
            ], Response::HTTP_UNAUTHORIZED);
        }

        $sessions = SessionCaisse::where('caisse_id', $caisse->id)
            ->whereNull('fermeture_ts')
            ->get();

        foreach ($sessions as $session) {
            $session->update([
                'fermeture_ts' => now(),
                'etat'         => 'FERMEE',
                'updated_by'   => $user->id,
            ]);
        }
        $caisse->update([
            'secret_code' => Hash::make($request->new_secret_code),
            'is_default_secret_code' => true,
            'updated_by' => $user->id,
        ]);

        $caisse->update([
            'position' => 'close',
            'updated_by' => $user->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => __('Code secret modifié avec succès.')
        ], 200);
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::print_data_caisses_by_centre
     * @permission_desc Imprimer les états de caisses par utilisateur
     */
    public function print_data_caisses_by_centre(Request $request)
    {
        try {
            $centreId = $request->header('centre');
            if (!$centreId) {
                return response()->json([
                    'message' => 'Centre non fourni'
                ], 400);
            }

            $validated = $request->validate([
                'caisse_id'  => ['required'],
                'start_date' => ['required', 'date'],
                'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
            ], [
                'caisse_id.required' => 'Caisse non sélectionné.',
            ]);

            $caisseId   = $validated['caisse_id'];
            $start_date = \Illuminate\Support\Carbon::parse($validated['start_date'])->startOfDay();
            $end_date   = \Illuminate\Support\Carbon::parse($validated['end_date'])->endOfDay();

            $result = SessionElement::with([
                'centre',
                'creator',
                'updater',
                'facture.prestation.client',
                'caisse',
                'regulation_method',
                'regulation',
                'prestation'
            ])
                ->where('centre_id', $centreId)
                ->where('caisse_id', $caisseId)
                ->whereBetween('created_at', [$start_date, $end_date])
                ->orderBy('created_at', 'ASC')
                ->get();

            if ($result->isEmpty()) {
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $caisse = Caisse::with('user')->find($caisseId);

            $session = $caisse?->sessions()
                ->where('caisse_id', $caisseId)
                ->whereBetween('created_at', [$start_date, $end_date])
                ->orderBy('created_at', 'desc')
                ->first();

            $centre = Centre::with(['medias' => function ($q) {
                $q->where('name', 'logo');
            }])->find($centreId);

            $media = $centre?->medias->first();

            $data = [
                'result'  => $result,
                'logo'    => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre'  => $centre,
                'start'   => $start_date,
                'caisse'  => $caisse,
                'session' => $session,
                'end'     => $end_date,
            ];

            $fileName = strtoupper('etats-caisses-' . now()->format('YmdHis')) . '.pdf';
            $folderPath = 'storage/etats-caisses';
            $filePath   = $folderPath . '/' . $fileName;

            if (!is_dir($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            save_browser_shot_pdf(
                view: 'pdfs.etats-caisses.etats-caisses',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: 'pdfs.reports.factures.footer',
            );

            if (!file_exists($filePath)) {
                return response()->json([
                    'message' => 'Le fichier PDF n\'a pas été généré.'
                ], 500);
            }

            $base64 = base64_encode(file_get_contents($filePath));

            return response()->json([
                'result'   => $result,
                'base64'   => $base64,
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error'    => 'Erreur de validation',
                'messages' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'error'   => 'Une erreur est survenue',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @return JsonResponse
     *
     * @permission CaisseController::print_data_caisses_by_centre_id
     * @permission_desc Imprimer les états de caisses par centre
     */
    public function print_data_caisses_by_centre_id(Request $request)
    {
        try {
            $centreId = $request->header('centre');
            if (!$centreId) {
                return response()->json([
                    'message' => 'Centre non fourni'
                ], 400);
            }

            $validated = $request->validate([
                'start_date' => ['required', 'date'],
                'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
            ]);

            $start_date = \Illuminate\Support\Carbon::parse($validated['start_date'])->startOfDay();
            $end_date   = \Illuminate\Support\Carbon::parse($validated['end_date'])->endOfDay();

            $result = SessionElement::query()
                ->with([
                    'creator',
                    'updater',
                    'facture.prestation.client',
                    'facture.sessionElements.regulation_method',
                    'facture.sessionElements.regulation',
                    'caisse',
                    'regulation_method',
                    'prestation',
                ])
                ->where('centre_id', $centreId)
                ->whereBetween('created_at', [$start_date, $end_date])
                ->orderBy('created_at', 'ASC')
                ->get();

            if ($result->isEmpty()) {
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $centre = Centre::with(['medias' => fn ($q) => $q->where('name', 'logo')])->find($centreId);
            $media  = $centre?->medias->first();

            $data = [
                'result' => $result,
                'logo'   => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre' => $centre,
                'start'  => $start_date,
                'end'    => $end_date,
            ];

            $fileName   = 'etats-caisses-by-centre-' . now()->format('YmdHis') . '.pdf';
            $folderPath = 'storage/etats-caisses-by-centre';
            $filePath   = $folderPath . '/' . $fileName;

            if (!is_dir($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            save_browser_shot_pdf(
                view: 'pdfs.etats-caisses-by-centre.etats-caisses-by-centre',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: 'pdfs.reports.factures.footer',
                format: 'A4',
            );

            if (!file_exists($filePath)) {
                return response()->json([
                    'message' => 'Le fichier PDF n\'a pas été généré.'
                ], 500);
            }

            return response()->json([
                'result'   => $result,
                'base64'   => base64_encode(file_get_contents($filePath)),
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error'    => 'Erreur de validation',
                'messages' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'error'   => 'Une erreur est survenue',
                'message' => $e->getMessage(),
            ], 500);
        }
    }


    public function autoCloseSessions()
    {
        $auth = auth()->user();

        DB::beginTransaction();

        try {

            $sessions = SessionCaisse::whereNull('fermeture_ts')
                ->where('etat', 'OUVERTE')
                ->where('ouverture_ts', '<=', Carbon::now()->subMinutes(2))
                ->get();

            foreach ($sessions as $session) {

                $grandeCaisse = Caisse::where('centre_id', $session->centre_id)
                    ->where('is_primary', true)
                    ->first();

                if (!$grandeCaisse) {
                    continue;
                }

                $montant = $session->current_sold ?? 0;

                TransfertFondsTampon::create([
                    'caisse_depart_id' => $session->caisse_id,
                    'caisse_reception_id' => $grandeCaisse->id,
                    'session_id' => $session->id,
                    'status' => 'pending',
                    'montant_send' => $montant,
                    'send_by' => $auth->id,
                    'created_by' => $auth->id,
                    'centre_id' => $session->centre_id,
                    'type' => 'AUTO_CLOSE',
                    'validated_by' => $auth->id,
                    'validated_at' => now(),
                ]);


                $session->update([
                    'fermeture_ts' => now(),
                    'fonds_fermeture' => $montant,
                    'fonds_fermeture_exactly' => $montant,
                    'etat' => 'FERMEE',
                    'updated_by' => $auth->id
                ]);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Sessions clôturées automatiquement avec succès'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function controlSession(Request $request)
    {
        $request->validate([
            'enabled' => 'required|boolean'
        ]);

        $enabled = $request->enabled;

        $count = Caisse::where('is_active', true)->update([
            'can_start_session' => $enabled,
            'session_control_status' => $enabled ? 'active' : 'blocked',
            'session_control_expires_at' => now()->addDay(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => $enabled
                ? "Ouverture autorisée pour $count caisses (24h)"
                : "Ouverture bloquée pour $count caisses (24h)"
        ]);
    }



    /**
     * @return JsonResponse
     *
     * @permission CaisseController::get_sold_caisse_by_day
     * @permission_desc Imprimer le solde journalier des caisses
     */
    public function get_sold_caisse_by_day(Request $request, $caisse_id = null)
    {
        try {
            $centreId = $request->header('centre');
            if (!$centreId) {
                return response()->json([
                    'message' => 'Centre non fourni'
                ], 400);
            }

            $validated = $request->validate([
                'start_date' => ['required', 'date'],
                'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
            ]);

            $start_date = Carbon::parse($validated['start_date'])->startOfDay();
            $end_date   = Carbon::parse($validated['end_date'])->endOfDay();

            $result = SessionCaisse::query()
                ->with([
                    'creator',
                    'updator',
                    'utilisateur',
                    'caisse',
                ])
                ->where('centre_id', $centreId)
                ->whereBetween('created_at', [$start_date, $end_date])
                ->when(!empty($caisse_id), fn ($q) => $q->where('caisse_id', $caisse_id))
                ->orderBy('created_at', 'ASC')
                ->get();

            if ($result->isEmpty()) {
                return response()->json([
                    'message' => 'Aucune donnée trouvée.'
                ], 404);
            }

            $caisse = !empty($caisse_id)
                ? Caisse::where('id', $caisse_id)->where('centre_id', $centreId)->first()
                : $result->first()?->caisse;

            $centre = Centre::with(['medias' => fn ($q) => $q->where('name', 'logo')])->find($centreId);
            $media  = $centre?->medias->first();

            $data = [
                'caisse' => $caisse,
                'result' => $result,
                'logo'   => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre' => $centre,
                'start'  => $start_date,
                'end'    => $end_date,
            ];

            $fileName   = Str::upper('SOLDE-JOURNALIE-CAISSES') . '-' . now()->format('YmdHis') . '.pdf';
            $folderPath = 'storage/solde-journaliers-caisses';
            $filePath   = $folderPath . '/' . $fileName;

            if (!is_dir($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            save_browser_shot_pdf(
                view: 'pdfs.solde-journaliers-caisses.solde-journaliers-caisses',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: 'pdfs.reports.factures.footer',

            );

            if (!file_exists($filePath)) {
                return response()->json([
                    'message' => 'Le fichier PDF n\'a pas été généré.'
                ], 500);
            }

            return response()->json([
                'result'   => $result,
                'base64'   => base64_encode(file_get_contents($filePath)),
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message'  => 'Erreur de validation',
                'messages' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('get_sold_caisse_by_day error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur serveur',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::print_prestations_by_centre
     * @permission_desc Imprimer la feuille journalière des caisses
     */
    public function print_prestations_by_centre(Request $request)
    {
        try {
            $centreId = $request->header('centre');
            if (!$centreId) {
                return response()->json([
                    'message' => 'Centre non fourni'
                ], 400);
            }

            $validated = $request->validate([
                'start_date' => ['required', 'date'],
                'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
            ]);

            $start_date = Carbon::parse($validated['start_date'])->startOfDay();
            $end_date   = Carbon::parse($validated['end_date'])->endOfDay();

            $prestations = Prestation::query()
                ->where('centre_id', $centreId)
                ->whereBetween('created_at', [$start_date, $end_date])
                ->with([
                    'createdBy',
                    'factures.regulations.regulationMethod',
                ])
                ->get();

            if ($prestations->isEmpty()) {
                return response()->json([
                    'message' => 'Aucune donnée trouvée'
                ], 404);
            }

            $result = [];

            foreach ($prestations->groupBy(fn ($p) => $p->createdBy?->id ?? '') as $creatorId => $userPrestations) {
                $userName = $userPrestations->first()?->createdBy?->nom_utilisateur ?? '';
                $prestationsData = [];
                $userTotalGeneral = 0;

                $groupedByType = $userPrestations->groupBy(
                    fn ($p) => \App\Enums\TypePrestation::label($p->type)
                );

                foreach ($groupedByType as $typeName => $typePrestations) {
                    $paymentMethods = [];
                    $typeTotal = 0;

                    foreach ($typePrestations as $prestation) {
                        foreach ($prestation->factures ?? [] as $facture) {
                            foreach ($facture->regulations ?? [] as $regulation) {
                                $methodName = strtoupper(trim($regulation->regulationMethod?->name ?? ''));
                                $amount = (float) ($regulation->amount ?? 0);

                                if ($methodName !== '') {
                                    $paymentMethods[$methodName] = ($paymentMethods[$methodName] ?? 0) + $amount;
                                }
                                $typeTotal += $amount;
                            }
                        }
                    }

                    $userTotalGeneral += $typeTotal;
                    $prestationsData[$typeName] = [
                        'modes'      => $paymentMethods,
                        'total_type' => $typeTotal,
                    ];
                }

                $result[] = [
                    'user_id'       => $creatorId,
                    'user_name'     => $userName,
                    'prestations'   => $prestationsData,
                    'total_general' => $userTotalGeneral,
                ];
            }

            $centre = Centre::with(['medias' => fn ($q) => $q->where('name', 'logo')])->find($centreId);
            $media  = $centre?->medias->first();

            $data = [
                'result' => $result,
                'logo'   => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
                'centre' => $centre,
                'start'  => $start_date,
                'end'    => $end_date,
            ];

            $fileName   = \Illuminate\Support\Str::upper('FEUILLE-ROUTE-JOURNALIERE-CAISSE') . '-' . now()->format('YmdHis') . '.pdf';
            $folderPath = 'storage/feuille-route-journaliere-caisse';
            $filePath   = $folderPath . '/' . $fileName;

            if (!is_dir($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            save_browser_shot_pdf(
                view: 'pdfs.feuille-route-journaliere.feuille-route-journaliere',
                data: $data,
                folderPath: $folderPath,
                path: $filePath,
                margins: [5, 5, 5, 5],
                footer: 'pdfs.reports.factures.footer',
            );

            if (!file_exists($filePath)) {
                return response()->json([
                    'message' => 'Le fichier PDF n\'a pas été généré.'
                ], 500);
            }

            return response()->json([
                'result'   => $result,
                'base64'   => base64_encode(file_get_contents($filePath)),
                'url'      => $filePath,
                'filename' => $fileName,
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message'  => 'Erreur de validation',
                'messages' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Une erreur est survenue lors de la génération du rapport.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }


    /**
     * @return JsonResponse
     *
     * @permission CaisseController::statsCaisseByCenter
     * @permission_desc Statistiques journaliers sur les caisses
     */
    public function statsCaisseByCenter(Request $request)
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
            $startDate = Carbon::parse($startDateInput, $timezone)->startOfDay();
            $endDate = Carbon::parse($endDateInput, $timezone)->endOfDay();
        } elseif ($dateInput) {
            $startDate = Carbon::parse($dateInput, $timezone)->startOfDay();
            $endDate = Carbon::parse($dateInput, $timezone)->endOfDay();
        } else {
            // Par défaut : Journée d'hier (N-1)
            $startDate = Carbon::yesterday($timezone)->startOfDay();
            $endDate = Carbon::yesterday($timezone)->endOfDay();
        }

        $stats = DB::table('transfert_fonds_tampons')
            ->where('centre_id', $centreId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select(
                DB::raw("DATE(created_at) as date"),
                DB::raw("CAST(COUNT(id) AS UNSIGNED) as total_operations"),
                DB::raw("CAST(COALESCE(SUM(montant_send), 0) AS DOUBLE) as total_general"),

                DB::raw("CAST(COUNT(CASE WHEN status = 'validated' THEN 1 END) AS UNSIGNED) as count_valide"),
                DB::raw("CAST(COUNT(CASE WHEN status = 'pending' THEN 1 END) AS UNSIGNED) as count_en_attente"),
                DB::raw("CAST(COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS UNSIGNED) as count_annule"),

                DB::raw("CAST(COALESCE(SUM(CASE WHEN status = 'validated' THEN montant_send ELSE 0 END), 0) AS DOUBLE) as total_valide"),
                DB::raw("CAST(COALESCE(SUM(CASE WHEN status = 'pending' THEN montant_send ELSE 0 END), 0) AS DOUBLE) as total_en_attente"),
                DB::raw("CAST(COALESCE(SUM(CASE WHEN status = 'cancelled' THEN montant_send ELSE 0 END), 0) AS DOUBLE) as total_annule")
            )
            ->groupBy(DB::raw("DATE(created_at)"))
            ->orderBy('date', 'ASC')
            ->get();

        return response()->json([
            'message' => 'Statistiques de caisse par jour récupérées avec succès.',
            'centre_id' => $centreId,
            'periode' => [
                'start_date' => $startDate->toDateTimeString(),
                'end_date'   => $endDate->toDateTimeString(),
            ],
            'data' => $stats
        ], 200);
    }


    public function PrintStatsByCaisseByCenter(Request $request)
    {
        $centreId = $request->header('centre');

        if (!$centreId) {
            return response()->json([
                'message' => 'Centre non fourni'
            ], 400);
        }

        $start_date = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::today()->startOfDay();

        $end_date = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::today()->endOfDay();

        $status = $request->input('status');

        $query = TransfertFondsTampon::with([
            'caisse_depart',
            'caisse_reception',
            'sender',
            'updater',
            'creator',
            'centre',
            'validated',
            'rejected',
            'session'
        ])
            ->where('centre_id', $centreId)
            ->whereBetween('created_at', [$start_date, $end_date])
            ->when($status, function ($q) use ($status) {
                return $q->where('status', $status);
            });

        \Log::info('COUNT SESSIONS', [
            'count' => $query->count()
        ]);
        $result = $query->orderBy('created_at', 'ASC')->get();

        if ($result->isEmpty()) {
            return response()->json([
                'message' => 'Aucune donnée trouvée.'
            ], 404);
        }

        $centre = Centre::find($centreId);
        $media = $centre?->medias()->where('name', 'logo')->first();

        $data = [
            'result' => $result,
            'logo' => $media ? 'storage/' . $media->path . '/' . $media->filename : '',
            'centre' => $centre,
            'start' => $start_date,
            'end' => $end_date,
            'status' => $status
        ];

        $fileName = Str::upper('ETATS-CAISSES') . '-' . ($status ? Str::upper($status) . '-' : '') . now()->format('YmdHis') . '.pdf';
        $folderPath = 'storage/solde-journaliers-caisses';
        $filePath = $folderPath . '/' . $fileName;

        if (!file_exists($folderPath)) {
            mkdir($folderPath, 0755, true);
        }

        save_browser_shot_pdf(
            view: 'pdfs.etats-caisses-by-stats.etats-caisses-by-stats',
            data: $data,
            folderPath: $folderPath,
            path: $filePath,
            margins: [15, 10, 15, 10],
            footer: 'pdfs.reports.factures.footer',
            format: 'A4',
        );

        if (!file_exists($filePath)) {
            return response()->json([
                'message' => 'Le fichier PDF n\'a pas été généré.'
            ], 500);
        }


        $pdfContent = file_get_contents($filePath);
        $base64 = base64_encode($pdfContent);

        return response()->json([
            'result' => $result,
            'base64' => $base64,
            'url' => $filePath,
            'filename' => $fileName,
        ], 200);
    }


}
