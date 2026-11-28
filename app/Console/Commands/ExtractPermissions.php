<?php

namespace App\Console\Commands;

use App\Models\CategoryPermission;
use App\Models\Permission;
use App\Models\PermissionCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use ReflectionClass;
use ReflectionMethod;

class ExtractPermissions extends Command
{
    protected $signature = 'permissions:extract';
    protected $description = 'Synchronise les permissions avec les annotations des contrôleurs et les catégorise par menu.';

    protected string $defaultManualModule = 'Autres Modules';
    protected array $manualPermissions = [
        'view_all_dossier_consultations' => [
            'description' => 'Afficher tous les dossiers de consultations',
            'category' => 'Gestion des dossiers de consultations',
            'modules' => ['Gestion des prestations'],
        ],
        'view_own_dossier_consultations' => [
            'description' => 'Afficher mes dossiers de consultations en tant que médecin',
            'category' => 'Gestion des dossiers de consultations',
            'modules' => ['Gestion des prestations'],
        ],
        'view_created_dossier_consultations' => [
            'description' => 'Afficher les dossiers de consultations que j\'ai créés',
            'category' => 'Gestion des dossiers de consultations',
            'modules' => ['Gestion des prestations'],
        ],
        'view_access_for_caisses' => [
            'description' => 'Afficher le menu principal de gestion des caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules','Gestion du laboratoire'],
        ],
        'view_settings_for_caisses' => [
            'description' => 'Afficher le menu de configuration des caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules','Gestion du laboratoire'],
        ],
        'AUTO_CLOSE_CASH_SESSIONS' => [
            'description' => 'Autoriser la fermeture automatique des sessions de caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules','Gestion du laboratoire'],
        ],
        'MANAGE_CASH_CUMULS' => [
            'description' => 'Activer ou désactiver le calcul automatique des totaux journaliers des sessions de caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules','Gestion du laboratoire'],
        ],

        'view_access_amount_for_open_caisses' => [
            'description' => 'Afficher le solde d\'ouverture des caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules','Gestion du laboratoire'],
        ],
        'view_access_for_prestations_and_facturations' => [
            'description' => 'Afficher le menu principal de gestion des prestations et des facturations',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des prestations','Autres Modules','Gestion du laboratoire'],
        ],
        'view_access_for_campagnes' => [
            'description' => 'Afficher le menu principal de gestion des campagnes',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des prestations','Autres Modules','Gestion du laboratoire'],
        ],
        'view_resultats_for_campagnes' => [
            'description' => 'Afficher les resultats de la campagne',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des prestations','Autres Modules','Gestion du laboratoire'],
        ],
        'view_access_for_first_settings_of_systems' => [
            'description' => 'Afficher le menu principal des paramètres applicatifs',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Paramètres Applicatifs','Autres Modules'],
        ],
        'view_access_for_first_settings_of_facturations' => [
            'description' => 'Afficher le menu principal des paramètres de facturations',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Paramètres Facturations','Autres Modules'],
        ],
        'view_access_for_first_settings_of_laboratoire' => [
            'description' => 'Afficher le menu principal de saisie des résultats du laboratoire',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion du laboratoire','Autres Modules'],
        ],
        'view_access_for_assurance' => [
            'description' => 'Afficher le menu principal des assurances',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des prestations','Autres Modules'],
        ],
        'view_access_for_g_stocks' => [
            'description' => 'Afficher le menu principal de gestions des stocks',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des stocks','Autres Modules'],
        ],
        'actions_caisses_users' => [
            'description' => 'Gérer les actions des utilisateurs sur les caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'view_all_caisses' => [
            'description' => 'Accéder à la liste de toute les caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'view_my_caisses' => [
            'description' => 'Donner la possibilité à un utilisateur de voir ces caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'view_all_sessions_caisses' => [
            'description' => 'Accéder à toutes les sessions de caisses par centre',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'view_my_sessions_caisses' => [
            'description' => 'Donner la possibilité à un utilisateur de voir ces sessions de caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'view_all_transferts' => [
            'description' => 'Accéder à tous mes transferts de caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'view_my_transferts' => [
            'description' => 'Donner la possiblité à un utilisateur de voir ces transferts de caisses',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des caisses','Autres Modules'],
        ],
        'ActionClient' => [
            'description' => 'Accéder à toute les actions des clients',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des prestations','Autres Modules'],
        ],
        'Authorizations' => [
            'description' => 'Paramètres d\'autorisations' ,
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des rapports','Paramètres Applicatifs','Gestion des prestations','Paramètres Facturations','Autres Modules','Gestion des caisses','Gestion des stocks','Gestion du laboratoire'],
        ],
        'REPORTS_AND_STATISTICS' => [
            'description' => 'Rapports et statistiques',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des rapports','Paramètres Applicatifs','Gestion des prestations','Paramètres Facturations','Autres Modules','Gestion des caisses','Gestion des stocks','Gestion du laboratoire'],
        ],
        'ReportAccess' => [
            'description' => 'Afficher le menu des rapports de factures',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des rapports','Autres Modules'],
        ],
        'OthersReports' => [
            'description' => 'Afficher le menu principal des rapports supplémentaires',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion des rapports','Autres Modules'],
        ],
        'ConfigurationsRendezVous' => [
            'description' => 'Afficher le menu principal des rendez vous',
            'category' => 'Gestion des rendez vous',
            'modules' => ['Gestion des prestations','Autres Modules'],
        ],
        'ELC' => [
            'description' => 'Afficher le menu principal des éléments courants',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Paramètres Applicatifs','Autres Modules'],
        ],
        'view_access_for_first_config_of_laboratoire' => [
            'description' => 'Afficher le menu principal des configurations du laboratoire',
            'category' => 'Permissions supplémentaires',
            'modules' => ['Gestion du laboratoire','Autres Modules'],
        ],
        'view_access_for_order_number' => [
            'description' => 'Afficher le numéro d\'ordre des consultants',
            'category' => 'Gestion des consultants',
            'modules' => ['Gestion du laboratoire','Autres Modules','Gestion des prestations'],
        ],
        'view_access_for_nb_prestations' => [
            'description' => 'Afficher le nombre de prestations des consultants',
            'category' => 'Gestion des consultants',
            'modules' => ['Gestion du laboratoire', 'Autres Modules','Gestion des prestations'],
        ],
        'view_consultants_to_pay' => [
            'description' => 'Afficher tous les consultants devant être payés',
            'category' => 'Gestion des consultants',
            'modules' => ['Gestion du laboratoire', 'Autres Modules','Gestion des prestations'],
        ],
        'view_and_update_prestations' => [
            'description' => 'Consulter et mettre à jour les prestations effectuées par les consultants',
            'category' => 'Gestion des prestations',
            'modules' => ['Gestion du laboratoire', 'Autres Modules', 'Gestion des prestations'],
        ],
        'process_secretary_payment' => [
            'description' => 'Effectuer ou afficher les paiements par la secrétaire',
            'category' => 'Gestion des consultants',
            'modules' => ['Gestion du laboratoire', 'Autres Modules','Gestion des prestations'],
        ],
        'VIEW_ACCESS_FOR_RENDEZ_VOUS' => [
            'description' => "Afficher le bouton de traitement des dossiers des patients",
            'category' => 'Gestion des dossiers de consultations',
            'modules' => ['Gestion des prestations','Autres Modules'],
        ],
        'CANCEL_VALIDATION_FOR_EXAMNS' => [
            'description' => 'Dévalider la saisie des examens de laboratoire après avoir validé ou imprimé',
            'category'    => "Gestion des résultats d'examens",
            'modules'     => ['Gestion du laboratoire', 'Autres Modules'],
        ],
        'VIEW_DATA_FOR_DASHBOARD' => [
            'description' => 'Afficher et consulter le tableau de bord global et ses indicateurs',
            'category'    => "Permissions supplémentaires",
            'modules'     => ['Gestion des rapports','Paramètres Applicatifs','Gestion des prestations','Paramètres Facturations','Autres Modules','Gestion des caisses','Gestion des stocks','Gestion du laboratoire'],
        ],
        'VIEW_DATA_FOR_CONSULTANTS' => [
            'description' => 'Accéder au menu principal des consultants',
            'category'    => "Permissions supplémentaires",
            'modules'     => ['Gestion des prestations','Autres Modules','Gestion du laboratoire'],
        ],
        'VIEW_DATA_FOR_CLIENTS' => [
            'description' => 'Accéder au menu principal des clients',
            'category'    => "Permissions supplémentaires",
            'modules'     => ['Gestion des prestations','Autres Modules','Gestion du laboratoire'],
        ],
        'ActionCentre' => [
            'description' => 'Accéder au menu actions du menu de gestion des centres',
            'category'    => 'Gestion des centres',
            'modules'     => ['Paramètres applicatifs'],
        ],
        'view_all_rdv_consultants' => [
            'description' => 'Afficher la liste de tous les rendez-vous (accès global)',
            'category'    => 'Gestion des rendez vous',
            'modules'     => ['Gestion des prestations', 'Autres Modules'],
        ],
        'view_own_rdv_consultant' => [
            'description' => 'Afficher uniquement les rendez-vous propres au consultant connecté',
            'category'    => 'Gestion des rendez vous',
            'modules'     => ['Gestion des prestations', 'Autres Modules'],
        ],
        'view_secretary_rdv_consultant' => [
            'description' => 'Afficher uniquement les rendez-vous créés par la secrétaire connectée',
            'category'    => 'Gestion des rendez vous',
            'modules'     => ['Gestion des prestations', 'Autres Modules'],
        ],
        'view_factures-regulate-batch-assurance' => [
            'description' => 'Afficher et régler les factures de prises en charge des assurances',
            'category'    => 'Gestion des prestations',
            'modules'     => ['Gestion des prestations', 'Autres Modules'],
        ],
        'view_factures-regulate-batch-client-associe' => [
            'description' => 'Afficher et régler les factures des clients associés',
            'category'    => 'Gestion des prestations',
            'modules'     => ['Gestion des prestations', 'Autres Modules'],
        ],
    ];

    public function handle(): void
    {
        $controllersPath = app_path('Http/Controllers');
        $permissions = [];

        $systemUser = User::where('login', 'SYSTEM')->first();
        $systemId = $systemUser?->id ?? 1;
        $superAdminRole = Role::find(1);

        // 🟢 Récupérer tous les centres pour les lier automatiquement aux permissions
        $centres = \App\Models\Centre::all();

        // 1️⃣ Extraction depuis les contrôleurs
        foreach ($this->getControllers($controllersPath) as $controller) {
            $this->extractPermissionsFromController($controller, $permissions);
        }

        $this->info("\n--- Synchronisation des permissions et modules ---");

        $validPermissions = [];

        // 🔁 Fonction interne pour éviter duplication
        $syncPermission = function ($name, $data) use (&$validPermissions, $systemId, $superAdminRole, $centres) {

            $categoryName = $data['category'] ?? 'Autres';
            $modules = $data['modules'] ?? [$this->defaultManualModule ?? 'AUTRES MODULES'];

            // ✅ Catégorie
            $category = PermissionCategory::firstOrCreate(
                ['name' => $categoryName],
                [
                    'description' => $categoryName,
                    'created_by' => $systemId,
                    'updated_by' => $systemId,
                ]
            );

            // ✅ Permission
            $permission = Permission::updateOrCreate(
                ['name' => $name],
                [
                    'description' => $data['description'] ?? '',
                    'category_id' => $category->id,
                    'system' => true,
                    'active' => true,
                    'created_by' => $systemId,
                    'updated_by' => $systemId,
                ]
            );

            $validPermissions[] = $permission->name;

            $centreSyncData = [];
            foreach ($centres as $centre) {
                $centreSyncData[$centre->id] = [
                    'created_by' => $systemId,
                    'updated_by' => $systemId,
                ];
            }
            if (method_exists($permission, 'centres')) {
                $permission->centres()->syncWithoutDetaching($centreSyncData);
            }

            $moduleIds = [];

            foreach ($modules as $moduleName) {
                $moduleSlug = \Str::slug($moduleName);

                $module = \App\Models\ModuleApplications::firstOrCreate(
                    ['slug' => $moduleSlug],
                    [
                        'name' => $moduleName,
                        'description' => $moduleName,
                        'is_active' => true,
                        'created_by' => $systemId,
                        'updated_by' => $systemId,
                    ]
                );

                $moduleIds[] = $module->id;
            }

            $permission->modules()->sync($moduleIds);

            $permission->module_id = $moduleIds[0] ?? null;
            $permission->save();

            if ($superAdminRole && !$superAdminRole->permissions()->where('permission_id', $permission->id)->exists()) {
                $superAdminRole->permissions()->attach($permission->id, [
                    'created_by' => $systemId,
                    'updated_by' => $systemId,
                ]);
            }

            $this->info("✅ Permission synchronisée (et liée à tous les centres) : {$permission->name}");
        };

        foreach ($permissions as $controller => $methods) {
            ksort($methods);
            usort($methods, fn($a, $b) => strcmp($a['permission'], $b['permission']));

            foreach ($methods as $perm) {
                $syncPermission($perm['permission'], [
                    'description' => $perm['permission_desc'] ?? '',
                    'category' => $perm['category'] ?? 'Autres',
                    'modules' => $perm['modules'] ?? [$this->defaultManualModule ?? 'AUTRES MODULES'],
                ]);
            }
        }

        // Traitement sécurisé des permissions manuelles
        $manuals = property_exists($this, 'manualPermissions') ? $this->manualPermissions : [];
        if (!empty($manuals)) {
            foreach ($manuals as $name => $data) {
                $syncPermission($name, [
                    'description' => $data['description'] ?? '',
                    'category' => $data['category'] ?? 'Autres',
                    'modules' => $data['modules'] ?? [$this->defaultManualModule ?? 'AUTRES MODULES'],
                ]);
            }
        }

        Permission::where('system', true)
            ->whereNotIn('name', $validPermissions)
            ->get()
            ->each(function ($permission) {
                $permission->modules()->detach(); // important
                if (method_exists($permission, 'centres')) {
                    $permission->centres()->detach();
                }
                $permission->delete();
                $this->warn("🗑️ Permission supprimée : {$permission->name}");
            });

        $usedCategoryIds = Permission::pluck('category_id')->unique()->filter();
        PermissionCategory::whereNotIn('id', $usedCategoryIds)->each(function ($category) {
            $category->delete();
            $this->warn("🗑️ Catégorie supprimée : {$category->name}");
        });

        \App\Models\ModuleApplications::doesntHave('permissions')
            ->get()
            ->each(function ($module) {
                $module->delete();
                $this->warn("🗑️ Module supprimé : {$module->name}");
            });

        // 🟢 Sécurité globale finale : Rattache toutes les permissions existantes (ex: ActionCentre) aux centres si ce n'est pas fait
        $allPermissions = Permission::all();
        foreach ($allPermissions as $p) {
            $centreSyncData = [];
            foreach ($centres as $centre) {
                $centreSyncData[$centre->id] = [
                    'created_by' => $systemId,
                    'updated_by' => $systemId,
                ];
            }
            if (method_exists($p, 'centres')) {
                $p->centres()->syncWithoutDetaching($centreSyncData);
            }
        }

        $this->info("\n✅ Synchronisation complète terminée !");
    }

    /**
     * Extraction des permissions depuis un contrôleur avec catégorie et modules multiples
     */
    private function extractPermissionsFromController(string $controller, array &$permissions): void
    {
        if (!class_exists($controller)) return;

        $reflection = new \ReflectionClass($controller);

        $doc = $reflection->getDocComment() ?: '';

        $category = $this->extractTagValue($doc, '@permission_category') ?: 'AUTRES';

        $modules = $this->extractTagValues($doc, '@permission_module');
        if (empty($modules)) {
            $modules = ['AUTRES MODULES'];
        }

        // Parcours des méthodes publiques
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $docComment = $method->getDocComment();
            if (!$docComment) continue;

            $permission     = $this->extractTagValue($docComment, '@permission');
            $permissionDesc = $this->extractTagValue($docComment, '@permission_desc') ?? '';

            if ($permission) {
                $permissions[$controller][$method->getName()] = [
                    'permission'      => $permission,
                    'permission_desc' => $permissionDesc,
                    'category'        => $category,
                    'modules'         => $modules, // tableau de modules
                ];
            }
        }
    }

    /**
     * Récupère toutes les valeurs d'un tag dans un docblock
     */
    private function extractTagValues(string $doc, string $tag): array
    {
        preg_match_all('/' . preg_quote($tag, '/') . '\s+(.+)/', $doc, $matches);
        return isset($matches[1]) ? array_map('trim', $matches[1]) : [];
    }

    /**
     * Récupère tous les contrôleurs d'un répertoire récursivement
     */
    private function getControllers(string $directory, string $namespace = 'App\\Http\\Controllers'): array
    {
        $controllers = [];

        foreach (scandir($directory) as $file) {
            if (in_array($file, ['.', '..'])) continue;

            $fullPath = $directory . DIRECTORY_SEPARATOR . $file;

            if (is_dir($fullPath)) {
                $controllers = array_merge(
                    $controllers,
                    $this->getControllers($fullPath, $namespace . '\\' . $file)
                );
            } elseif (pathinfo($file, PATHINFO_EXTENSION) === 'php') {
                $controllers[] = $namespace . '\\' . pathinfo($file, PATHINFO_FILENAME);
            }
        }

        return $controllers;
    }

    /**
     * Récupère la catégorie définie dans le contrôleur via @permission_category
     */
    private function extractControllerCategory(string $controller): ?string
    {
        $reflection = new \ReflectionClass($controller);
        return $reflection->getDocComment()
            ? $this->extractTagValue($reflection->getDocComment(), '@permission_category')
            : null;
    }

    /**
     * Extrait une seule valeur d’un tag dans un docblock
     */
    private function extractTagValue(string $doc, string $tag): ?string
    {
        return preg_match('/' . preg_quote($tag, '/') . '\s+(.+)/', $doc, $matches)
            ? trim($matches[1])
            : null;
    }
}
