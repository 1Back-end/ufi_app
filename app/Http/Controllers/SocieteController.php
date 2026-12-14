<?php

namespace App\Http\Controllers;

use App\Http\Requests\SocieteRequest;
use App\Models\Client;
use App\Models\Societe;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * @permission_category Gestion des sociétés
 * @permission_module Paramètres Applicatifs
 */
class SocieteController extends Controller
{
    /**
     * @return JsonResponse
     *
     * @permission SocieteController::index
     * @permission_desc Afficher la liste des sociétés
     */
    public function index()
    {
        return response()->json([
            'societes' => Societe::with(['createBy:id,nom_utilisateur', 'updatedBy:id,nom_utilisateur'])
                ->when(\request()->input('search'), function ($query) {
                    $query->where('nom_soc_cli', 'like', '%' . request()->input('search') . '%');
                })
                ->orderBy('created_at', 'desc')
                ->paginate(
                    perPage: request()->input('per_page', 25),
                    page: request()->input('page', 1)
                )
        ]);
    }

    /**
     * @param SocieteRequest $request
     * @return JsonResponse
     *
     * @permission SocieteController::store
     * @permission_desc Créer une société
     */
    public function store(SocieteRequest $request)
    {
//        $auth = auth()->user();
        // $auth = User::first();
        $auth = auth()->user();
        $societe = Societe::create([
            'nom_soc_cli' => $request->nom_soc_cli,
            'tel_soc_cli' => $request->tel_soc_cli,
            'Adress_soc_cli' => $request->Adress_soc_cli,
            'num_contrib_soc_cli' => $request->num_contrib_soc_cli,
            'email_soc_cli' => $request->email_soc_cli,
            'create_by' => $auth->id,
            'updated_by' => $auth->id,
        ]);

        return response()->json([
            'message' => 'Societe created successfully',
            'societe' => $societe
        ], Response::HTTP_CREATED);
    }

    /**
     * @param SocieteRequest $request
     * @param Societe $societe
     * @return JsonResponse
     *
     * @permission SocieteController::update
     * @permission_desc Mise à jour d’une société
     */
    public function update(SocieteRequest $request, Societe $societe)
    {
        // $auth = User::first();
        $auth = auth()->user();

        $data = array_merge($request->all(), ['update_by' => $auth->id]);

        $societe->update($data);

        return response()->json([
            'message' => 'Societe updated successfully'
        ], Response::HTTP_ACCEPTED);
    }

    /**
     * @param Societe $societe
     * @return JsonResponse
     *
     * @permission SocieteController::destroy
     * @permission_desc Supprimé une société.
     */
    public function destroy(Societe $societe)
    {
        if ($societe->clients()->count() > 0) {
            return response()->json([
                'message' => 'Societe ne peut-être supprimé car il est utilisé par un client'
            ], Response::HTTP_CONFLICT);
        }

        $societe->delete();

        return response()->json([
            'message' => 'Societe deleted successfully'
        ], Response::HTTP_ACCEPTED);
    }


    private const SIMILARITY_THRESHOLD = 0.8;
    /**
     * @return JsonResponse
     *
     * @permission SocieteController::getSocieteDuplicates
     * @permission_desc Afficher la liste des sociétées en doublons
     */
    public function getSocieteDuplicates(Request $request)
    {
        $societes = Societe::with(['createBy', 'updatedBy'])
            ->withCount('clients')
            ->get()
            ->values();

        if ($societes->isEmpty()) {
            return response()->json([
                'data' => [], 'total_groupes' => 0, 'total_societes' => 0,
            ]);
        }

        $count  = $societes->count();
        $tokens = [];
        $niu    = [];

        foreach ($societes as $i => $s) {
            $tokens[$i] = $this->nameTokens($s->nom_soc_cli);
            $niu[$i]    = $this->normalizeNiu($s->num_contrib_soc_cli);
        }

        $parent = range(0, $count - 1);

        $find = function ($x) use (&$parent) {
            while ($parent[$x] !== $x) {
                $parent[$x] = $parent[$parent[$x]];
                $x = $parent[$x];
            }
            return $x;
        };

        $union = function ($a, $b) use (&$parent, $find) {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$ra] = $rb;
            }
        };

        $niuBuckets = [];
        foreach ($niu as $i => $key) {
            if ($key !== '') {
                $niuBuckets[$key][] = $i;
            }
        }
        foreach ($niuBuckets as $indices) {
            for ($k = 1, $n = count($indices); $k < $n; $k++) {
                $union($indices[0], $indices[$k]);
            }
        }

        $blocks = [];
        foreach ($tokens as $i => $words) {
            foreach ($words as $w) {
                if (strlen($w) >= 4) {
                    $blocks[substr($w, 0, 4)][$i] = true;
                }
            }
        }

        foreach ($blocks as $members) {
            $ids = array_keys($members);
            $n   = count($ids);
            if ($n < 2) {
                continue;
            }
            for ($a = 0; $a < $n - 1; $a++) {
                for ($b = $a + 1; $b < $n; $b++) {
                    $i = $ids[$a];
                    $j = $ids[$b];

                    if ($find($i) === $find($j)) {
                        continue;
                    }

                    if ($this->namesSimilar($tokens[$i], $tokens[$j])) {
                        $union($i, $j);
                    }
                }
            }
        }
        $groups = [];
        for ($i = 0; $i < $count; $i++) {
            $groups[$find($i)][] = $societes[$i];
        }

        $duplicates = collect($groups)
            ->filter(fn ($g) => count($g) > 1)
            ->values()
            ->map(fn ($g) => collect($g)->sortByDesc('created_at')->values());

        return response()->json([
            'data'           => $duplicates,
            'total_groupes'  => $duplicates->count(),
            'total_societes' => $duplicates->sum(fn ($g) => $g->count()),
        ]);
    }

    /**
     * Découpe un nom en mots significatifs
     * "L'A .C" => ["A", "C"], "DE L'AFRIQUE" => ["AFRIQUE"]
     */
    private function nameTokens(?string $value): array
    {
        if (!$value || trim($value) === '') {
            return [];
        }

        $v = Str::upper(Str::ascii($value));
        $v = preg_replace('/[^A-Z0-9]+/', ' ', $v);

        $stop = [
            'DE', 'DU', 'DES', 'LA', 'LE', 'LES', 'L', 'D', 'ET', 'AU', 'AUX', 'EN',
            'SARL', 'SA', 'SAS', 'SUARL', 'ETS', 'STE', 'SOCIETE', 'LTD',
        ];

        return array_values(array_filter(
            explode(' ', trim($v)),
            fn ($w) => $w !== '' && !in_array($w, $stop, true)
        ));
    }

    /**
     * Deux mots correspondent si :
     *  - identiques
     *  - l'un est le début de l'autre (MONET => MONETIQUE, POLICE => POLICES)
     *  - une initiale correspond au début d'un mot (A => AFRIQUE)
     *  - 1 faute de frappe sur des mots longs
     */
    private function tokensMatch(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        [$short, $long] = strlen($a) <= strlen($b) ? [$a, $b] : [$b, $a];

        if (strlen($short) === 1) {
            return str_starts_with($long, $short);
        }

        if (strlen($short) >= 3 && str_starts_with($long, $short)) {
            return true;
        }

        return strlen($short) >= 6 && levenshtein($a, $b) <= 1;
    }

    private function namesSimilar(array $a, array $b): bool
    {
        if (count($a) < 2 || count($b) < 2) {
            return $a === $b && count($a) === 1;
        }

        $usedB    = [];
        $matchedA = [];
        $matches  = 0;

        foreach ($a as $i => $wa) {
            foreach ($b as $j => $wb) {
                if (!isset($usedB[$j]) && $wa === $wb) {
                    $usedB[$j] = true;
                    $matchedA[$i] = true;
                    $matches++;
                    break;
                }
            }
        }
        foreach ($a as $i => $wa) {
            if (isset($matchedA[$i])) {
                continue;
            }
            foreach ($b as $j => $wb) {
                if (!isset($usedB[$j]) && $this->tokensMatch($wa, $wb)) {
                    $usedB[$j] = true;
                    $matches++;
                    break;
                }
            }
        }

        $score = $matches / max(count($a), count($b));

        return $matches >= 2 && $score >= self::SIMILARITY_THRESHOLD;
    }

    private function normalizeNiu(?string $value): string
    {
        if (!$value) {
            return '';
        }

        $value = Str::upper(Str::ascii($value));
        $value = preg_replace('/[^A-Z0-9]/', '', $value);

        if (strlen($value) < 5
            || in_array($value, ['NA', 'NULL', 'AUCUN', 'NEANT'], true)
            || preg_match('/^(.)\1+$/', $value)) {
            return '';
        }

        return $value;
    }

    /**
     * @return JsonResponse
     *
     * @permission SocieteController::mergeDuplicates
     * @permission_desc Fusionner les fiches de sociétées en doublons
     */
    public function mergeDuplicates(Request $request)
    {
        $validated = $request->validate([
            'master_id'     => ['required', 'integer', 'exists:societes,id'],
            'duplicate_ids' => ['required', 'array', 'min:1'],
            'duplicate_ids.*' => ['required', 'integer', 'distinct', 'different:master_id', 'exists:societes,id'],
        ]);

        $masterId = (int) $validated['master_id'];
        $duplicateIds = array_map('intval', $validated['duplicate_ids']);

        try {
            $mergedSummary = DB::transaction(function () use ($masterId, $duplicateIds) {
                $master = Societe::findOrFail($masterId);

                $duplicates = Societe::whereIn('id', $duplicateIds)->get();
                if ($duplicates->isEmpty()) {
                    throw new \RuntimeException('Aucune société doublon trouvée.');
                }

                foreach ($duplicates as $duplicate) {
                    if (empty($master->num_contrib_soc_cli) && !empty($duplicate->num_contrib_soc_cli)) {
                        $master->num_contrib_soc_cli = $duplicate->num_contrib_soc_cli;
                    }
                    if (empty($master->tel_soc_cli) && !empty($duplicate->tel_soc_cli)) {
                        $master->tel_soc_cli = $duplicate->tel_soc_cli;
                    }
                    if (empty($master->email_soc_cli) && !empty($duplicate->email_soc_cli)) {
                        $master->email_soc_cli = $duplicate->email_soc_cli;
                    }
                    if (empty($master->Adress_soc_cli) && !empty($duplicate->Adress_soc_cli)) {
                        $master->Adress_soc_cli = $duplicate->Adress_soc_cli;
                    }
                }
                $master->save();

                $reassignedClientsCount = Client::whereIn('societe_id', $duplicateIds)
                    ->update(['societe_id' => $master->id]);

                $deletedSocietesCount = Societe::whereIn('id', $duplicateIds)->delete();

                return [
                    'master_id'                 => $master->id,
                    'merged_ids'                => $duplicateIds,
                    'reassigned_clients_count'  => $reassignedClientsCount,
                    'deleted_societes_count'    => $deletedSocietesCount,
                ];
            });

            return response()->json([
                'message' => 'Fusion des sociétés effectuée avec succès.',
                'data'    => $mergedSummary,
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message'  => 'Erreur de validation.',
                'errors'   => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            \Log::error('SocieteController::mergeDuplicates error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la fusion des sociétés.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
