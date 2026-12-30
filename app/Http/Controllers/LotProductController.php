<?php

namespace App\Http\Controllers;

use App\Imports\LotProduitsImport;
use App\Imports\UploadProduct;
use App\Models\Approvisionnement;
use App\Models\ApprovisionnementConditionnement;
use App\Models\LotProduit;
use App\Models\LotProduitConditionnement;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * @permission_category Gestion des lots de produits
 * @permission_module Gestion des stocks
 */

class LotProductController extends Controller
{
    /**
     * Display a listing of the resource.
     * @permission LotProductController::index
     * @permission_desc Afficher la liste des lots de  produits
     */
    public function index(Request $request)
    {
        $perPage = $request->input('limit', 25);
        $page = $request->input('page', 1);

        $query = LotProduit::with(["creator", "updater", "produit","emplacement","fournisseur","conditionnements.packaging",'manufacturer']);

        if ($days = $request->input('expiring_within_days')) {
            $thresholdDate = Carbon::now()->addDays((int)$days)->toDateString();
            $query->whereNotNull('date_peremption')
                ->where('date_peremption', '<=', $thresholdDate);
        }

        if ($search = trim($request->input('search'))) {
            $query->where(function ($query) use ($search) {

                $query->where('id', 'like', "%{$search}%")
                    ->orWhere('numero_lot_fabricant', 'like', "%{$search}%")
                    ->orWhere('date_peremption', 'like', "%{$search}%")
                    ->orWhere('date_reception', 'like', "%{$search}%")
                    ->orWhere('quantite_actuelle', 'like', "%{$search}%")
                    ->orWhere('statut', 'like', "%{$search}%")

                    ->orWhereHas('produit', function ($q) use ($search) {
                        $q->where('ref', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%")
                            ->orWhere('generic_name', 'like', "%{$search}%")
                            ->orWhere('manufacturer_reference', 'like', "%{$search}%")
                            ->orWhere('product_type', 'like', "%{$search}%")
                            ->orWhere('dosage', 'like', "%{$search}%")
                            ->orWhere('laboratory_family', 'like', "%{$search}%")
                            ->orWhere('storage_unit', 'like', "%{$search}%")
                            ->orWhere('consumption_unit', 'like', "%{$search}%")
                            ->orWhere('conversion_factor', 'like', "%{$search}%")
                            ->orWhere('alert_threshold', 'like', "%{$search}%")
                            ->orWhere('minimum_threshold', 'like', "%{$search}%")
                            ->orWhere('storage_temperature', 'like', "%{$search}%")
                            ->orWhere('purchase_price', 'like', "%{$search}%")
                            ->orWhere('price', 'like', "%{$search}%")
                            ->orWhere('facturable', 'like', "%{$search}%");
                    })

                    ->orWhereHas('emplacement', function ($q) use ($search) {
                        $q->where('zone_stockage', 'like', "%{$search}%")
                            ->orWhere('equipement', 'like', "%{$search}%")
                            ->orWhere('position_detaillee', 'like', "%{$search}%")
                            ->orWhere('is_active', 'like', "%{$search}%");
                    });
            });
        }

        $lots = $query->orderBy('date_peremption', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => $lots->items(),
            'current_page' => $lots->currentPage(),
            'last_page' => $lots->lastPage(),
            'total' => $lots->total(),
        ]);
    }


    public function getBatchesByProduct(Request $request)
    {
        $request->validate([
            'product_id'     => 'required|integer|exists:products,id',
            'emplacement_id' => 'nullable|integer|exists:emplacements_products,id',
        ]);

        $query = LotProduit::query()
            ->where('id_produit', $request->product_id)
            ->where('quantite_actuelle', '>', 0);

        if ($request->filled('emplacement_id')) {
            $query->where('id_emplacement', $request->emplacement_id);
        }

        $batches = $query->select([
            'id',
            'numero_lot_fabricant as batch_number',
            'quantite_actuelle as quantity',
            'date_peremption'
        ])
            ->orderBy('date_peremption', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $batches
        ], 200);
    }


    /**
     * Display a listing of the resource.
     * @permission LotProductController::store
     * @permission_desc Créer un lot de produits
     */
    public function store(Request $request)
    {
        $auth = auth()->user();

        $validator = Validator::make($request->all(), [
            'fournisseur_id'           => 'required|exists:fournisseurs,id',
            'numero_bon_livraison'     => 'nullable|string|max:255',
            'date_bon_livraison'       => 'required|date',
            'date_reception_effective' => 'nullable|date',

            'items'                                => 'required|array|min:1',
            'items.*.id_produit'                   => 'required|exists:products,id',
            'items.*.manufacturer_id'              => 'nullable|exists:product_manufacturers,id',
            'items.*.numero_lot'                   => 'nullable|string|max:255',
            'items.*.notes'                        => 'nullable|string',
            'items.*.quantite'                     => 'required|string|max:100',
            'items.*.pu'                           => 'required|numeric|min:0',
            'items.*.pt'                           => 'nullable|numeric|min:0',
            'items.*.date_peremption'              => 'required|date|after:today',
            'items.*.id_emplacement'               => 'required|exists:emplacements_products,id',

            'items.*.conditionnements'             => 'required|array|min:1',
            'items.*.conditionnements.*.id'        => 'required|exists:packagings,id',
            'items.*.conditionnements.*.quantite'  => 'required|numeric|min:0.01',
            'items.*.conditionnements.*.price'     => 'nullable|numeric|min:0',
            'items.*.conditionnements.*.pt'        => 'nullable|numeric|min:0',
        ], [
            'fournisseur_id.required'           => 'Le fournisseur est obligatoire.',
            'fournisseur_id.exists'             => 'Le fournisseur sélectionné est invalide.',
            'items.required'                    => 'Veuillez ajouter au moins un produit.',
            'items.*.id_produit.exists'         => 'Un produit sélectionné est invalide.',
            'items.*.manufacturer_id.exists'    => 'Le fabricant sélectionné est invalide.',
            'items.*.id_emplacement.exists'     => 'Un emplacement sélectionné est invalide.',
            'items.*.date_peremption.after'     => 'La date de péremption doit être supérieure à aujourd\'hui.',
            'items.*.conditionnements.required' => 'Chaque produit doit comporter au moins un conditionnement.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Les données sont invalides.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $numeroBonLivraison = $request->filled('numero_bon_livraison')
            ? trim($request->numero_bon_livraison)
            : 'BL-' . Carbon::now()->format('YmdHis');

        $dateReception = $request->date_reception_effective ?? $request->date_bon_livraison;

        DB::beginTransaction();

        try {
            $createdLots = [];
            $createdApprovisionnements = [];

            foreach ($request->items as $item) {
                $rawQuantite = trim((string) $item['quantite']);

                $dateFormatted = Carbon::parse($item['date_peremption'])->format('Ymd');
                $lotSaisi = isset($item['numero_lot']) ? trim((string) $item['numero_lot']) : '';

                if ($lotSaisi !== '') {
                    $numeroLotFabricant = $lotSaisi;
                } else {
                    $nextId = (LotProduit::max('id') ?? 0) + 1;
                    $prefixLot = 'LOT-' . str_pad($nextId, 5, '0', STR_PAD_LEFT);
                    $numeroLotFabricant = "{$prefixLot}-{$item['id_produit']}-{$dateFormatted}";
                }

                $manufacturerId = $item['manufacturer_id'] ?? null;
                $notes = isset($item['notes']) && trim((string) $item['notes']) !== ''
                    ? trim((string) $item['notes'])
                    : null;

                $lot = LotProduit::where('numero_lot_fabricant', $numeroLotFabricant)->first();

                if ($lot) {
                    $lot->quantite_actuelle = $rawQuantite;
                    $lot->date_peremption   = $item['date_peremption'];
                    $lot->date_reception    = $dateReception;
                    $lot->id_emplacement    = $item['id_emplacement'];
                    $lot->fournisseur_id    = $request->fournisseur_id;
                    $lot->manufacturer_id   = $manufacturerId ?? $lot->manufacturer_id;
                    $lot->notes             = $notes ?? $lot->notes;
                    $lot->updated_by        = $auth?->id;
                    $lot->save();
                } else {
                    $lot = LotProduit::create([
                        'numero_lot_fabricant' => $numeroLotFabricant,
                        'date_peremption'      => $item['date_peremption'],
                        'date_reception'       => $dateReception,
                        'quantite_actuelle'    => $rawQuantite,
                        'id_produit'           => $item['id_produit'],
                        'id_emplacement'       => $item['id_emplacement'],
                        'fournisseur_id'       => $request->fournisseur_id,
                        'manufacturer_id'      => $manufacturerId,
                        'notes'                => $notes,
                        'created_by'           => $auth?->id,
                        'updated_by'           => $auth?->id,
                    ]);
                }

                $createdLots[] = $lot;

                foreach ($item['conditionnements'] as $cond) {
                    LotProduitConditionnement::create([
                        'lot_produit_id'        => $lot->id,
                        'product_packagings_id' => $cond['id'],
                        'quantite'              => $cond['quantite'],
                        'price'                 => $cond['price'] ?? null,
                        'pt'                    => $cond['pt'] ?? null,
                        'created_by'            => $auth?->id,
                        'updated_by'            => $auth?->id,
                    ]);
                }

                if (isset($item['pu']) && (float) $item['pu'] > 0) {
                    Product::where('id', $item['id_produit'])->update([
                        'price' => $item['pu'],
                    ]);
                }

                $approvisionnement = Approvisionnement::create([
                    'purchase_order_id' => null,
                    'product_id'        => $item['id_produit'],
                    'emplacement_id'    => $item['id_emplacement'],
                    'order_number'      => $numeroBonLivraison,
                    'quantite_recue'    => $rawQuantite,
                    'batch_number'      => $numeroLotFabricant,
                    'expiration_date'   => $item['date_peremption'],
                    'received_date'     => $dateReception,
                    'created_by'        => $auth?->id,
                ]);

                $createdApprovisionnements[] = $approvisionnement;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Bon de commande et produits réceptionnés avec succès.',
                'data'    => [
                    'numero_bon_livraison' => $numeroBonLivraison,
                    'lots'                 => $createdLots,
                    'approvisionnements'   => $createdApprovisionnements,
                ],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l\'enregistrement.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }


    /**
     * Display a listing of the resource.
     * @permission LotProductController::update
     * @permission_desc Modifier un lot de produits
     */
    public function update(Request $request, $id)
    {
        $auth = auth()->user();

        // 1. Recherche du lot à modifier
        $lotActuel = LotProduit::find($id);

        if (!$lotActuel) {
            return response()->json([
                'success' => false,
                'message' => 'Lot introuvable.',
            ], 404);
        }

        // 2. Validation des données d'entrée
        $validator = Validator::make($request->all(), [
            'numero_lot_fabricant' => 'required|string|max:255',
            'date_peremption'      => 'required|date|after:today',
            'date_reception'       => 'required|date',
            'quantite_actuelle'    => 'required|integer|min:0',
            'id_produit'           => 'required|exists:products,id',
            'id_emplacement'       => 'required|exists:emplacements_products,id',
            'fournisseur_id'       => 'nullable|exists:fournisseurs,id',
            'justification'        => 'nullable|string|max:1000',
        ], [
            'id_produit.exists'     => 'Le produit sélectionné est invalide.',
            'id_emplacement.exists' => 'L\'emplacement sélectionné est invalide.',
            'fournisseur_id.exists' => 'Le fournisseur sélectionné est invalide.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Les données sont invalides.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $lotExistant = LotProduit::where('numero_lot_fabricant', $request->numero_lot_fabricant)
                ->where('id_produit', $request->id_produit)
                ->where('id_emplacement', $request->id_emplacement)
                ->where('id', '!=', $lotActuel->id)
                ->first();

            if ($lotExistant) {

                $nouvelleQuantite = $lotExistant->quantite_actuelle + $request->quantite_actuelle;

                $lotExistant->update([
                    'date_peremption'   => $request->date_peremption,
                    'date_reception'    => $request->date_reception,
                    'quantite_actuelle' => $nouvelleQuantite,
                    'fournisseur_id'    => $request->fournisseur_id,
                    'justification'     => $request->justification,
                    'updated_by'        => $auth->id,
                ]);

                $lotActuel->delete();

                $responseData = $lotExistant->fresh();
                $message = 'Ce lot existait déjà sur cet emplacement. Les quantités ont été fusionnées.';
            } else {
                $nouvelleQuantiteSpecifique = $lotActuel->quantite_actuelle + $request->quantite_actuelle;

                $lotActuel->update([
                    'numero_lot_fabricant' => $request->numero_lot_fabricant,
                    'date_peremption'      => $request->date_peremption,
                    'date_reception'       => $request->date_reception,
                    'quantite_actuelle'    => $nouvelleQuantiteSpecifique,
                    'id_produit'           => $request->id_produit,
                    'id_emplacement'       => $request->id_emplacement,
                    'fournisseur_id'       => $request->fournisseur_id,
                    'justification'        => $request->justification,
                    'updated_by'           => $auth->id,
                ]);

                $responseData = $lotActuel->fresh();
                $message = 'Lot mis à jour et stock incrémenté avec succès.';
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $message,
                'data'    => $responseData,
            ], 200);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la mise à jour.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission LotProductController::show
     * @permission_desc Afficher les détails d'un lot de produits
     */
    public function show(string $id)
    {
        try {
            $query = LotProduit::with(["creator", "updater", "produit","emplacement","fournisseur"])->findOrFail($id);

            return response()->json([
                'data' => $query,
                'message' => 'Détails du lot récupérés avec succès.'
            ], 200);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Lot non trouvé.'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Une erreur est survenue.',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     * @permission LotProductController::import_products
     * @permission_desc Importer les lots produits du Laboratoire
     */
    public function import_products(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {

            Excel::import(new LotProduitsImport(), $request->file('file'));

            return response()->json([
                'success' => true,
                'message' => 'Produits importés avec succès !',
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            Log::error("Erreur lors de l'importation des produits : " . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => "Erreur lors de l'importation du fichier : " . $e->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
