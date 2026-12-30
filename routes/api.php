<?php

use App\Http\Controllers\ActeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalysisTechniqueController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Authorization\PermissionController;
use App\Http\Controllers\CatPredefinedListController;
use App\Http\Controllers\CentreController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ConsultantController;
use App\Http\Controllers\ConsultantPrestationShareController;
use App\Http\Controllers\ConventionAssocieController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ElementPaillasseController;
use App\Http\Controllers\ElementResultController;
use App\Http\Controllers\ExamenController;
use App\Http\Controllers\FamilyExamController;
use App\Http\Controllers\GroupePopulationController;
use App\Http\Controllers\HopitalController;
use App\Http\Controllers\KbPrelevementController;
use App\Http\Controllers\PaillasseController;
use App\Http\Controllers\PaymentAccountController;
use App\Http\Controllers\PrefixController;
use App\Http\Controllers\ProformaController;
use App\Http\Controllers\RegulationController;
use App\Http\Controllers\RegulationMethodController;
use App\Http\Controllers\Reports\FacturationsController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\ServiceHopitalController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SexeController;
use App\Http\Controllers\SocieteController;
use App\Http\Controllers\SpecialiteController;
use App\Http\Controllers\StatusFamilialeController;
use App\Http\Controllers\SubFamilyExamController;
use App\Http\Controllers\TechniqueExamController;
use App\Http\Controllers\TitreController;
use App\Http\Controllers\TubePrelevementController;
use App\Http\Controllers\TypeActeController;
use App\Http\Controllers\TypeDocumentController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\AssureurController;
use App\Http\Controllers\FournisseurController;
use App\Http\Controllers\PriseEnChargeController;
use App\Http\Controllers\TypePrelevementController;
use App\Http\Controllers\TypeResultController;
use App\Http\Controllers\UploadExistingDataController;
use App\Http\Controllers\VoixTransmissionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\UniteProduitController;
use App\Http\Controllers\GroupProduitController;
use App\Http\Controllers\PrestationController;
use App\Http\Controllers\ProduitController;
use App\Http\Controllers\TypeconsultationController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\TypeSoinsController;
use App\Http\Controllers\SoinsController;
use App\Http\Controllers\OpsTblHospitalisationController;
use App\Http\Controllers\AssurableController;
use App\Http\Controllers\RendezVousController;
use App\Http\Controllers\ConfigTblSousCategorieAntecedentController;
use App\Http\Controllers\CategorieAntecedentController;
use App\Http\Controllers\OpsTblAntecedentController;
use App\Http\Controllers\ConfigTblCategoriesExamenPhysiqueController;
use App\Http\Controllers\ConfigTblTypeDiagnosticController;
use App\Http\Controllers\ConfigTblCategoriesEnquetesController;
use App\Http\Controllers\DossierConsultationController;
use App\Http\Controllers\OpsTblMotifConsultationController;
use App\Http\Controllers\ExamenPhysiqueController;
use App\Http\Controllers\OpsTblEnqueteController;
use App\Http\Controllers\OpsTblRapportConsultationController;
use App\Http\Controllers\OpsTblCertificatMedicalController;
use App\Http\Controllers\OrdonnanceController;
use App\Http\Controllers\DiagnosticController;
use App\Http\Controllers\ConfigTblTypeVisiteController;
use App\Http\Controllers\ConfigTblCategorieVisiteController;
use App\Http\Controllers\NurseController;
use App\Http\Controllers\OpsTblMiseEnObservationHospitalisationController;
use App\Http\Controllers\OpsTblReferreMedicalController;
use App\Http\Controllers\CategorieDiagnosticController;
use App\Http\Controllers\ConfigSousCategorieDiagnosticController;
use App\Http\Controllers\ConfigTblMaladieDiagnosticController;
use App\Http\Controllers\BilanActeRendezVousController;
use App\Http\Controllers\ClasseMaladieController;
use App\Http\Controllers\GroupeMaladieController;
use App\Http\Controllers\MaladieController;
use App\Http\Controllers\MaladieTypeDiagnosticController;
use App\Http\Controllers\StatistiqueController;
use App\Http\Controllers\RapportActeController;
use App\Http\Controllers\ExamensActesController;
use App\Imports\ImportAssociateClient;
use App\Imports\ImportConfigASC;
use App\Imports\ImportPredefinedList;
use App\Http\Controllers\PatientArchiveController;
use App\Http\Controllers\VentilationPriceController;
use App\Http\Controllers\CampagneController;
use App\Http\Controllers\CampagneFactureController;
use App\Http\Controllers\ResultatExamenCampagneFactureController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::middleware(['activity'])->group(function () {

    require __DIR__ . '/auth.php';
    require __DIR__ . '/authorization.php';
    require __DIR__ . '/admin.php';

    Route::middleware(['auth:sanctum','log.activity', 'user.change_password', 'check.permission'])->group(function () {

        Route::apiResource("archives_patients", PatientArchiveController::class);
        Route::apiResource('proforma', ProformaController::class);
        Route::patch('proforma/{id}/cancel', [ProformaController::class, 'cancel']);
        Route::get('proforma/{id}/print_proforma', [ProformaController::class, 'print_proforma']);
        Route::get('/partenaires/{id}/factures', [VentilationPriceController::class, 'getFacturesByPartenaire']);
        Route::get('/patients/partenaires', [VentilationPriceController::class, 'getPatientPartenaire']);

        Route::apiResource('campagnes', CampagneController::class);
        Route::patch('/campagnes/{id}/status', [CampagneController::class, 'changeStatus']);
        route::apiResource('facturations_campagnes',CampagneFactureController::class);

        Route::apiResource('examens_resultats_campagnes', ResultatExamenCampagneFactureController::class);
        Route::post('examens_resultats_campagnes/{id}/delivered', [ResultatExamenCampagneFactureController::class, 'make_resultats_delivered']);
        Route::get('examens_resultats_campagnes/{id}/print_resultat_facture_campagne', [ResultatExamenCampagneFactureController::class, 'print_resultat_facture_campagne']);
        Route::apiResource('regulated_factures_assurances', \App\Http\Controllers\VentilationAssuranceFactureController::class);

        Route::apiResource('sub_act_categories', \App\Http\Controllers\SubActeController::class);
        Route::patch('/sub_act_categories/{id}/is_active', [\App\Http\Controllers\SubActeController::class, 'updateStatus']);
        Route::get('/permissions_by_category', [PermissionController::class, 'permissionsByCategory']);

        Route::get('consolidation_caisses', [\App\Http\Controllers\CaisseController::class, 'getConsolidationCaisse']);
        Route::get('mini_caisses', [\App\Http\Controllers\CaisseController::class, 'getBigCaisse']);
        Route::get('getBigCaisseByCentre', [\App\Http\Controllers\CaisseController::class, 'getBigCaisseByCentre']);
        Route::get('getBigCaisseByCentreForMiniTransaction', [\App\Http\Controllers\CaisseController::class, 'getBigCaisseByCentreForMiniTransaction']);
        Route::apiResource('caisses', \App\Http\Controllers\CaisseController::class);
        Route::patch('/caisses/{id}/is_active', [\App\Http\Controllers\CaisseController::class, 'updateStatus']);
        Route::patch('/caisses/{id}/position', [\App\Http\Controllers\CaisseController::class, 'updatePosition']);
        Route::get('myCaisseStatus', [\App\Http\Controllers\CaisseController::class,'myCaisseStatus']);
        Route::patch('pauseMyCaisse', [\App\Http\Controllers\CaisseController::class,'pauseMyCaisse']);
        Route::patch('OpenMyCaisse', [\App\Http\Controllers\CaisseController::class,'OpenMyCaisse']);
        Route::patch('CloseMyCaisse', [\App\Http\Controllers\CaisseController::class,'CloseMyCaisse']);
        Route::post('transfertAmountInMyCaisse', [\App\Http\Controllers\CaisseController::class,'initTransfer']);
        Route::patch('/transferts/validate_multiple', [\App\Http\Controllers\CaisseController::class,'validateTransfer']);
        Route::patch('/transferts/revalidate_multiple', [\App\Http\Controllers\CaisseController::class,'revalidateTransfer']);
        Route::patch('/transferts/reject_multiple', [\App\Http\Controllers\CaisseController::class,'rejectTransfer']);
        Route::post('/transferts/cancel', [\App\Http\Controllers\CaisseController::class, 'cancelTransfer']);
        Route::post('/caisses/change_secret_code', [\App\Http\Controllers\CaisseController::class, 'changeSecretCode']);
        Route::post('caisses/change_secret_code_in_users', [\App\Http\Controllers\CaisseController::class, 'change_secret_code']);
        Route::post('caisses/forgot_secret_code_for_my_caisses', [\App\Http\Controllers\CaisseController::class, 'forgot_secret_code_for_my_caisses']);
        Route::get('print_data_caisses_by_centre', [\App\Http\Controllers\CaisseController::class, 'print_data_caisses_by_centre']);
        Route::get('print_data_caisses_by_centreId', [\App\Http\Controllers\CaisseController::class, 'print_data_caisses_by_centre_id']);
        Route::get('/print_sold_by_day/{caisse_id}', [\App\Http\Controllers\CaisseController::class, 'get_sold_caisse_by_day']);
        Route::post('caisses/auto_close_cash_sessions', [\App\Http\Controllers\CaisseController::class, 'autoCloseSessions']);
        Route::get('stats_by_center', [\App\Http\Controllers\CaisseController::class, 'statsCaisseByCenter']);
        Route::post('/caisses/{id}/regularize', [\App\Http\Controllers\CaisseController::class, 'regularizeCaisse']);
        Route::post('print_stats_caisse', [\App\Http\Controllers\CaisseController::class, 'PrintStatsByCaisseByCenter']);

        Route::post('/sessions/auto_close', function () {app(\App\Services\SessionCaisseService::class)->autoClose(auth()->id());
            return response()->json([
                'status' => 'success',
                'message' => 'Fermeture exécutée après activation'
            ]);
        });
        Route::post('/caisses/control_session', [\App\Http\Controllers\CaisseController::class, 'controlSession']);
        Route::get('/prestations/print_by_centre', [\App\Http\Controllers\CaisseController::class, 'print_prestations_by_centre']);



        Route::get('sessions_caisses/list_transferts_caisses', [\App\Http\Controllers\SessionCaisseController::class,'get_transfert_caisse']);
        Route::get('sessions_caisses/get_transfert_caisse_virtuel', [\App\Http\Controllers\SessionCaisseController::class,'get_transfert_caisse_virtuel']);
        Route::get('sessions_caisses/get_all_my_transferts', [\App\Http\Controllers\SessionCaisseController::class,'get_all_my_transferts']);
        Route::apiResource('sessions_caisses', \App\Http\Controllers\SessionCaisseController::class);
        Route::post('/transferts_fonds/retransfer', [\App\Http\Controllers\SessionCaisseController::class, 'retransfer']);

        Route::apiResource('mouvements_caisses', \App\Http\Controllers\MouvementCaisseController::class);
        Route::post('store_transaction_between_big_caisses', [\App\Http\Controllers\MouvementCaisseController::class,'store_transaction_between_big_caisses']);
        Route::patch('validateTransferBetweenBigCaisses/{id}/validate', [\App\Http\Controllers\MouvementCaisseController::class,'validateTransferBetweenBigCaisses']);
        Route::get('get_transfert_big_caisse_virtuel', [\App\Http\Controllers\MouvementCaisseController::class,'get_transfert_big_caisse_virtuel']);
        Route::patch('rejectTransferBetweenBigCaisses/{id}/reject', [\App\Http\Controllers\MouvementCaisseController::class,'rejectTransferBetweenBigCaisses']);
        Route::get('/permissions_by_category', [PermissionController::class, 'permissionsByCategory']);


        Route::apiResource('module_applications', \App\Http\Controllers\ModuleApplicationsController::class);
        Route::get('/modules/{uuid}/permissions', [\App\Http\Controllers\ModuleApplicationsController::class, 'get_permissions_by_module']);
        Route::patch('module_applications/{uuid}/is_active', [\App\Http\Controllers\ModuleApplicationsController::class, 'toggleActive']);

        Route::apiResource('facture_assurances_store', \App\Http\Controllers\ReglementAssuranceController::class);
        Route::get('/get_facture_paid', [\App\Http\Controllers\ReportController::class, 'print_data_validated']);
        Route::get('/get_facture_not_paid', [\App\Http\Controllers\ReportController::class, 'print_data_not_close']);
        Route::get('/print_data_not_assurance_with_associate', [\App\Http\Controllers\ReportController::class, 'print_data_not_assurance_with_associate']);
        Route::apiResource('consultant_titles', \App\Http\Controllers\TitreController::class);
        Route::patch('consultant_titles/{id}/is_active', [\App\Http\Controllers\TitreController::class, 'updateStatus']);

        Route::controller(CentreController::class)->prefix('centres')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/{centre}', 'show');
            Route::post('/{centre}', 'update');
            Route::delete('/{centre}', 'destroy');
        });

        Route::get('/countries', [CountryController::class, 'index']);

        Route::controller(ClientController::class)->prefix('clients')->group(function () {
            Route::get('/init-data', 'initData');
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/{client}', 'show');
            Route::put('/{client}', 'update');
            Route::delete('/{client}', 'destroy');
            Route::patch('/{client}/status', 'updateStatus');
            Route::get('/export/clients', 'export');
            Route::post('/search-duplicates', 'searchDuplicates');
            Route::get('/print-fidelity-card/{client}', 'printFidelityCard');
        });
        Route::apiResource('convention-associe', ConventionAssocieController::class)->except(['destroy', 'show']);
        Route::patch('/convention-associe/{convention_associe}/activate', [ConventionAssocieController::class, 'activate']);

        Route::apiResource('sexes', SexeController::class)->except(['show']);
        Route::apiResource('status-familiales', StatusFamilialeController::class)->except(['show']);
        Route::apiResource('type-documents', TypeDocumentController::class)->except(['show']);
        Route::apiResource('societes', SocieteController::class)->except(['show']);
        Route::apiResource('prefixes', PrefixController::class)->except(['show']);
        Route::apiResource('type-actes', TypeActeController::class)->except(['show']);
        Route::patch('/type-actes/{typeActe}/activate', [TypeActeController::class, 'changeStatus']);

        Route::apiResource('actes', ActeController::class);
        Route::patch('/actes/{acte}/activate', [ActeController::class, 'changeStatus']);
        Route::post('/actes/import', [ActeController::class, 'import']);
        Route::get('/print_rapports_actes', [ActeController::class, 'PrintRapportActes']);
        Route::get('actes/print_rapports_actes_by_type/{typeActeId}', [ActeController::class, 'PrintRapportActesByCotations']);
        Route::get('/print_rapports_assurances', [ActeController::class, 'PrintRapportActesForAssurances']);
        Route::get('/prints_tarifaire_actes/assurance/{assurance}', [ActeController::class, 'print_tarifsActes_byAssurance']);

        Route::get('/prestations/stats/by_delivery_channel', [PrestationController::class, 'getStatsByDeliveryChannel']);

        Route::get('prestations/types', [PrestationController::class, 'typePrestation']);
        Route::get('prestations/types_visites', [PrestationController::class, 'typeVisitePrestation']);
        Route::post('prestations/{prestation}', [PrestationController::class, 'update']);
        Route::post('prestations/{prestation}/facture', [PrestationController::class, 'saveFacture']);
        Route::post('prestations/{prestation}/ajuster', [PrestationController::class, 'adjust']);
        Route::patch('prestations/{prestation}/change-state', [PrestationController::class, 'changeState']);
        Route::patch('/prestations/{id}/change_consultant', [PrestationController::class, 'changeConsultant']);
        Route::get('/deleted_by_date', [PrestationController::class, 'get_all_prestations_deleted']);
        Route::get('/prestations_by_regulated', [PrestationController::class, 'get_count_prestations_by_regulated']);
        Route::get('delivered_today', [PrestationController::class, 'indexDeliveredToday']);
        Route::get('delivered_examens_stats', [PrestationController::class, 'get_delivered_examens_by_date']);
        Route::post('/update_status_examen_for_prestations', [PrestationController::class, 'updateStatusExamen']);
        Route::post('prestations/{prestation}/cancel', [PrestationController::class, 'cancel']);
        Route::get('prestations_cancel', [PrestationController::class, 'cancel_prestation']);
        Route::apiResource('prestations', PrestationController::class)->except(['update']);




        Route::apiResource('regulation-methods', RegulationMethodController::class)->except(['show', 'destroy']);
        Route::patch('regulation-methods/{regulationMethod}/activate', [RegulationMethodController::class, 'activate']);
        Route::apiResource('regulations', RegulationController::class)->except(['show', 'index', 'destroy']);
        Route::post('/regulations/{regulation}', [RegulationController::class, 'cancel']);
        Route::get("/factures/in-progress", [PrestationController::class, 'getFacturesInProgress']);
        Route::get("/factures/paid", [PrestationController::class, 'getFacturesPaid']);
        Route::post('/factures/calculate', [PrestationController::class, 'calculateFactureAmounts']);
        Route::post('/special-regulations', [RegulationController::class, 'specialRegulation']);
        Route::post('/factures/regulates_items_for_facture', [RegulationController::class, 'updateSpecialRegulationItems']);
        Route::post('/ignore-factures', [RegulationController::class, 'ignoreFacture']);
        Route::post('/print-facture-assurance', [PrestationController::class, 'printFactureAssurance']);
        Route::post('/print-facture-assurance-paid', [PrestationController::class, 'printFactureAssurancePaid']);
        Route::post('/factures/motif-contentieux', [PrestationController::class, 'saveMotifContentieux']);
        Route::post('/factures/reset-validation', [PrestationController::class, 'resetValidationFactures']);

        Route::apiResource('assureurs',AssureurController::class);
        Route::patch('assureurs/{id}/is_active', [FournisseurController::class, 'update_status']);
        Route::get('principal_assurances', [AssureurController::class, 'getAssureursPrincipaux']);
        Route::get('assureurs/{id}/quotation-code', [AssureurController::class, 'getQuotationCode']);
        Route::get('assureurs/{id}/hospitalisations', [AssureurController::class, 'getHospitalisations']);









        Route::apiResource('prise_en_charges',PriseEnChargeController::class);
        Route::get('fournisseurs/{id}/is_active', [FournisseurController::class, 'update_status']);

        Route::apiResource('fournisseurs',FournisseurController::class);
        Route::patch('fournisseurs/{id}/is_active', [FournisseurController::class, 'update_status']);
        Route::get('exports_all_fournisseurs_in_excel', [FournisseurController::class, 'export_in_excel']);
        Route::get('exports_all_fournisseurs_in_pdf', [FournisseurController::class, 'export_in_pdf']);

        Route::apiResource('emplacements_products',\App\Http\Controllers\EmplacementsProductController::class);
        Route::patch('emplacements_products/{id}/is_active', [\App\Http\Controllers\EmplacementsProductController::class, 'update_status']);

        Route::apiResource('product_manufacturers',\App\Http\Controllers\ProductManufacturerController::class);
        Route::patch('product_manufacturers/{id}/is_active', [\App\Http\Controllers\ProductManufacturerController::class, 'updateStatus']);

        Route::apiResource('products',ProduitController::class);
        Route::patch('products/{id}/is_active', [ProduitController::class, 'updateStatus']);
        Route::patch('/products/{id}/toggle_suspended', [ProduitController::class, 'updateSuspendedStatus']);
        Route::patch('/products/{id}/toggle_out_of_stock', [ProduitController::class, 'updateOutOfStockStatus']);
        Route::get('products/emplacements/{idEmplacement}/produits', [ProduitController::class, 'Get_Product_By_Emplacement']);
        Route::get('products/products_by_type/{idTypeProduit}', [ProduitController::class, 'Get_Product_By_Emplacement']);
        Route::get('exports_all_products_in_excel', [ProduitController::class, 'import']);
        Route::get('exports_all_products_in_pdf', [ProduitController::class, 'tarifaire_products']);
        Route::get('/products/fiche_stock/{idEmplacement?}/{idTypeProduit?}', [ProduitController::class, 'print_fiche_stocks']);
        Route::post('exports_products_by_interface', [ProduitController::class, 'import_products']);
        Route::post('exports_lot_products_by_center', [\App\Http\Controllers\LotProductController::class, 'import_products']);

        Route::apiResource('packagings',\App\Http\Controllers\PackagingController::class);
        Route::patch('packagings/{id}/is_active', [\App\Http\Controllers\PackagingController::class, 'updateStatus']);
        Route::get('exports_all_packagings_in_excel', [\App\Http\Controllers\PackagingController::class, 'export_in_excel']);

        Route::apiResource('product_dosages', \App\Http\Controllers\ProductDosageController::class);
        Route::patch('product_dosages/{id}/is_active', [\App\Http\Controllers\ProductDosageController::class, 'updateStatus']);

        Route::apiResource('inventaires',\App\Http\Controllers\InventaireController::class);
        Route::post('inventaires/{id}/validate', [\App\Http\Controllers\InventaireController::class, 'validateInventory']);

        Route::apiResource('lots_products',\App\Http\Controllers\LotProductController::class);
        Route::get('/product_batches', [\App\Http\Controllers\LotProductController::class, 'getBatchesByProduct']);
        Route::get('enums/purchaseOrderTypes',[\App\Http\Controllers\EnumController::class,'purchaseOrderTypes']);
        Route::get('enums/PurchaseOrderStatus',[\App\Http\Controllers\EnumController::class,'PurchaseOrderStatus']);
        Route::get('enums/StockAdjustmentStatus',[\App\Http\Controllers\EnumController::class,'StockAdjustmentStatus']);
        Route::get('enums/RendezVousStatus',[\App\Http\Controllers\EnumController::class,'RendezVousStatus']);
        Route::get('enums/InvoiceStatus',[\App\Http\Controllers\EnumController::class,'InvoiceStatus']);
        Route::get('enums/AntecedentSubType',[\App\Http\Controllers\EnumController::class,'AntecedentSubType']);
        Route::get('enums/AntecedentType',[\App\Http\Controllers\EnumController::class,'AntecedentType']);
        Route::get('enums/DayOfWeek',[\App\Http\Controllers\EnumController::class,'DayOfWeek']);
        Route::get('enums/AppointmentType',[\App\Http\Controllers\EnumController::class,'AppointmentType']);


        Route::apiResource('product_types',\App\Http\Controllers\ProductTypeController::class);
        Route::patch('product_types/{id}/is_active', [\App\Http\Controllers\ProductTypeController::class, 'updateStatus']);
        Route::get('exports_all_product_types_in_excel', [\App\Http\Controllers\ProductTypeController::class, 'export_in_excel']);


        Route::apiResource('purchase_orders',\App\Http\Controllers\PurchaseOrderController::class);
        Route::patch('purchase_orders/{id}/cancel', [\App\Http\Controllers\PurchaseOrderController::class, 'cancel']);
        Route::patch('purchase_orders/{id}/validate', [\App\Http\Controllers\PurchaseOrderController::class, 'validate']);
        Route::post('purchase_orders/{id}/receive', [\App\Http\Controllers\PurchaseOrderController::class, 'receive']);
        Route::patch('purchase_orders/{id}/confirm_reception', [\App\Http\Controllers\PurchaseOrderController::class, 'toggleConfirmation']);


        Route::apiResource('transferts_stocks',\App\Http\Controllers\TransfertStockController::class);
        Route::post('transferts_stocks/{id}/cancel', [\App\Http\Controllers\TransfertStockController::class, 'cancel']);
        Route::post('transferts_stocks/{id}/reject', [\App\Http\Controllers\TransfertStockController::class, 'reject']);
        Route::post('transferts_stocks/{id}/validate', [\App\Http\Controllers\TransfertStockController::class, 'validateTransfert']);

        Route::apiResource('stocks_regularisations',\App\Http\Controllers\StocksRegularisationController::class);
        Route::patch('stocks_regularisations/{id}/validate', [\App\Http\Controllers\StocksRegularisationController::class, 'validate']);


        Route::apiResource('rendez_vous', RendezVousController::class);
        Route::get('/print-appointments', [RendezVousController::class, 'print_appointments']);
        Route::post('create_new_rdv', [\App\Http\Controllers\RendezVousController::class, 'create_new_rdv']);
        Route::put('update_rendez_vous/{id}', [\App\Http\Controllers\RendezVousController::class, 'update_rendez_vous']);
        Route::get('rdvconsultantIndex', [\App\Http\Controllers\RendezVousController::class, 'rdvconsultantIndex']);
        Route::post('close_rdv', [\App\Http\Controllers\RendezVousController::class, 'close_rdv']);
        Route::post('no_show_rdv', [\App\Http\Controllers\RendezVousController::class, 'no_show_rdv']);
        Route::get('exports_all_rendez_vous_in_excel', [\App\Http\Controllers\RendezVousController::class, 'export_in_excel']);
        Route::post('rendez_vous_bulk_deliver_imaging', [RendezVousController::class, 'bulkDeliverImagingResults']);
        Route::post('rendez_vous_bulk_deliver_nursing', [RendezVousController::class, 'bulkDeliverNursingResults']);
        Route::patch('rendez-vous/{id}/status', [\App\Http\Controllers\RendezVousController::class, 'updateStatus']);
        Route::apiResource('dossier_locations', \App\Http\Controllers\DossierLocationController::class);
        Route::patch('dossier_locations/{id}/is_active', [\App\Http\Controllers\DossierLocationController::class, 'updateStatus']);
        Route::get('/clients/{clientId}/last_appointments', [RendezVousController::class, 'dernieresChronologies']);
        Route::get('/clients/{clientId}/last_parameters', [RendezVousController::class, 'dernieresParametres']);
        Route::get('/clients/{clientId}/last_diagnostic_patients', [RendezVousController::class, 'derniersDiagnostics']);
        Route::post('/diagnostic-patients', [RendezVousController::class, 'storeDiagnostic']);
        Route::post('/bilan-patients', [RendezVousController::class, 'storeBilan']);
        Route::get('/clients/{clientId}/last_bilan_patients', [RendezVousController::class, 'derniersBilans']);
        Route::get('registre-medecine-generale', [ClientController::class, 'registreGeneraliste']);

        Route::apiResource('dossiers_consultations', DossierConsultationController::class);
        Route::post('dossiers_consultations/{id}/update', [\App\Http\Controllers\DossierConsultationController::class, 'update_dossiers']);
        Route::get('exports_all_dossiers_consultations_in_excel', [\App\Http\Controllers\DossierConsultationController::class, 'export_in_excel']);
        Route::apiResource('ops_tbl_rapport_consultations', OpsTblRapportConsultationController::class);
        Route::get('exports_rapport_consultations_in_excel', [\App\Http\Controllers\OpsTblRapportConsultationController::class, 'export_in_excel']);
        Route::apiResource('ops_tbl_antecedents', OpsTblAntecedentController::class);
        Route::get('ops_tbl_antecedents/client/{client_id}', [\App\Http\Controllers\OpsTblAntecedentController::class, 'index']);

        Route::apiResource('config_examen_physiques', ConfigTblCategoriesExamenPhysiqueController::class);
        Route::patch('config_examen_physiques/{id}/status', [ConfigTblCategoriesExamenPhysiqueController::class, 'updateStatus']);

        Route::apiResource('config_enquetes', ConfigTblCategoriesEnquetesController::class);
        Route::patch('config_enquetes/{id}/status', [ConfigTblCategoriesEnquetesController::class, 'updateStatus']);

        Route::apiResource('type_soins', TypeSoinsController::class);
        Route::patch('type_soins/{id}/status', [TypeSoinsController::class, 'updateStatus']);

        Route::apiResource('soins', SoinsController::class);
        Route::patch('soins/{id}/status', [SoinsController::class, 'updateStatus']);
        Route::get('print_soins_list', [SoinsController::class, 'Tarfication_Soins']);


        Route::apiResource('type_consultants', TypeconsultationController::class);
        Route::patch('type_consultants/{id}/status', [TypeconsultationController::class, 'updateStatus']);

        Route::apiResource('consultations', ConsultationController::class);
        Route::patch('consultations/{id}/status', [ConsultationController::class, 'updateStatus']);
        Route::get('print_consultations_list', [ConsultationController::class, 'Tarifications']);

        Route::apiResource('quotations', QuotationController::class);
        Route::patch('quotations/{id}/status',[QuotationController::class, 'update_status']);
        Route::get('/quotations-data-code',[QuotationController::class, 'getAllCodesAndTaux']);


        Route::apiResource('examen_physiques', ExamenPhysiqueController::class);
        Route::apiResource('ops_tbl_enquetes', OpsTblEnqueteController::class);

        Route::apiResource('config_tbl_categorie_visites', ConfigTblCategorieVisiteController::class);
        Route::get('/categories/{id}/types-parents', [\App\Http\Controllers\ConfigTblCategorieVisiteController::class, 'getTypesParents']);
        Route::patch('config_tbl_categorie_visites/{id}/status', [\App\Http\Controllers\ConfigTblCategorieVisiteController::class, 'updateStatus']);

        Route::apiResource('ops_tbl_motif_consultations', OpsTblMotifConsultationController::class);

        Route::apiResource('bilan_acte_rendez_vous', BilanActeRendezVousController::class);
        Route::apiResource('consultation_report_exams', ExamensActesController::class);
        Route::apiResource('consultation_report_actes', RapportActeController::class);
        Route::apiResource('config_type_diagnostics', ConfigTblTypeDiagnosticController::class);
        Route::patch('config_type_diagnostics/{id}/status', [\App\Http\Controllers\ConfigTblTypeDiagnosticController::class, 'updateStatus']);


        Route::apiResource('diseases',MaladieController::class);
        Route::patch('diseases/{id}/status', [\App\Http\Controllers\MaladieController::class, 'updateStatus']);

        Route::apiResource('disease_classes', ClasseMaladieController::class);
        Route::patch('disease_classes/{id}/status', [\App\Http\Controllers\ClasseMaladieController::class, 'updateStatus']);

        Route::apiResource('disease_groups', GroupeMaladieController::class);
        Route::patch('disease_groups/{id}/status', [\App\Http\Controllers\GroupeMaladieController::class, 'updateStatus']);

        Route::apiResource('disease_diagnostics', MaladieTypeDiagnosticController::class);
        Route::get('consultants/duplicates', [ConsultantController::class, 'getDuplicates']);
        Route::post('consultants/merge_duplicates', [ConsultantController::class, 'mergeConsultantDuplicates']);
        Route::get('clients_duplicates', [ClientController::class, 'getDuplicates']);
        Route::get('societes_duplicates', [SocieteController::class, 'getSocieteDuplicates']);
        Route::post('/societes/merge_duplicates', [SocieteController::class, 'mergeDuplicates']);
        Route::post('clients/merge_duplicates', [ClientController::class, 'mergeDuplicates']);
        Route::get('/consultants/{consultantId}/disponibilites', [ConsultantController::class, 'get_disponibilite_by_consultant']);

        Route::apiResource('consultants', ConsultantController::class);
        Route::put('consultants/{id}/status', [\App\Http\Controllers\ConsultantController::class, 'updateStatus']);
        Route::get('consultants/planning_patient', [\App\Http\Controllers\ConsultantController::class, 'PlanningConsultant']);
        Route::get('exports_all_consultants', [\App\Http\Controllers\ConsultantController::class, 'export']);
        Route::apiResource('prescriptions', OrdonnanceController::class);


        Route::apiResource('kits', \App\Http\Controllers\KitProductController::class);
        Route::patch('kits/{id}/status', [\App\Http\Controllers\KitProductController::class, 'updateStatus']);

        Route::apiResource('consultant_specialties', \App\Http\Controllers\SpecialiteController::class);
        Route::patch('consultant_specialties/{id}/status', [\App\Http\Controllers\SpecialiteController::class, 'updateStatus']);

        Route::apiResource('consultant_hopitals', \App\Http\Controllers\HopitalController::class);
        Route::patch('consultant_hopitals/{id}/status', [\App\Http\Controllers\HopitalController::class, 'updateStatus']);

        Route::apiResource('consultants_service_hospitals', \App\Http\Controllers\ServiceHopitalController::class);
        Route::patch('consultants_service_hospitals/{id}/status', [\App\Http\Controllers\ServiceHopitalController::class, 'updateStatus']);

        Route::get('/patients/{clientId}/dossiers-recents', [DossierConsultationController::class, 'getPatientLastFolders']);
        Route::get('/patients/{clientId}/rendez-vous-recents', [DossierConsultationController::class, 'getPatientLastRendezVous']);
        Route::get('/patients/{clientId}/motifs-recents', [DossierConsultationController::class, 'getPatientLastMotifs']);
        Route::get('/patients/{clientId}/antecedents-recents', [DossierConsultationController::class, 'getPatientLastAntecedents']);
        Route::get('/patients/{clientId}/examen-physique-systemes', [DossierConsultationController::class, 'getPatientExamenPhysiqueEtSystemes']);
        Route::get('/patients/{clientId}/rapports-consultation', [DossierConsultationController::class, 'getPatientRapportsConsultation']);


        Route::apiResource('delivery_channels', \App\Http\Controllers\DeliveryChannelController::class);
        Route::patch('delivery_channels/{deliveryChannel}/is_active', [\App\Http\Controllers\DeliveryChannelController::class, 'updateStatus']);
        Route::get('prestations_by_delivery_channel', [\App\Http\Controllers\DeliveryChannelController::class, 'get_resultats_by_chanal_delivey']);

        Route::get('/dashboard/nursing', [DashboardController::class, 'get_data_for_nursing']);
        Route::get('/dashboard/imagerie', [DashboardController::class, 'get_data_for_imagerie']);
        Route::get('/dashboard/secretariat_stats_prestations_and_factures', [DashboardController::class, 'get_prestations_and_factures']);
        Route::get('/dashboard/secretariat_stats_factures_and_encaissements', [DashboardController::class, 'get_factures_and_encaissements']);
        Route::get('/dashboard/users_connected', [DashboardController::class, 'getConnectedUsersByDate']);
        Route::get('/dashboard/consultant_payments', [DashboardController::class, 'getConsultantPaymentsByDate']);
        Route::get('/dashboard/assurance_summary', [DashboardController::class, 'get_facture_for_assurance']);
        Route::get('/dashboard/partenaire_summary', [DashboardController::class, 'get_facture_for_partner']);
        Route::get('/dashboard/consultants/payments_stats', [DashboardController::class, 'get_paid_consultant_payments']);
        Route::get('/dashboard/insurance_recoveries', [DashboardController::class, 'getInsuranceRecoveriesKpi']);
        Route::get('/dashboard/kpi/system-activity', [DashboardController::class, 'systemActivityKpi']);
        Route::get('/dashboard/get_prestations_canceled', [DashboardController::class, 'get_prestations_canceled']);
        Route::get('/dashboard/clients_stats', [DashboardController::class, 'getClientsStats']);
        Route::get('/dashboard/prestations_stats', [DashboardController::class, 'getPrestationsStats']);
        Route::get('/dashboard/rendez_vous_stats', [DashboardController::class, 'getRendezVousStats']);
        Route::get('/dashboard/transferts_valides_stats', [DashboardController::class, 'getTransfertsValidesStats']);
        Route::get('/dashboard/transferts_tampon_repartition_stats', [DashboardController::class, 'getTransfertsTamponRepartitionStats']);
        Route::get('/dashboard/prestations_cancellation_stats', [DashboardController::class, 'getPrestationsAnnuleesStats']);
        Route::get('/dashboard/solde_journalier_stats', [DashboardController::class, 'getSoldeJournalierStats']);
        Route::get('/dashboard/encaissements_curve_stats', [DashboardController::class, 'getEncaissementsCurveStats']);
        Route::get('/dashboard/encaissements_by_method_stats', [DashboardController::class, 'getEncaissementsByMethodStats']);


        Route::controller(OpsTblHospitalisationController::class)->prefix('hospitalisations')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            route::get('/data', 'get_data');
            Route::post('/create', 'store');
            Route::put('/edit/{id}', 'update');
            Route::put('update_status/{id}/status/{status}', 'updateStatus');
            Route::get('/{id}/pu',  'getPuByHospitalisationId');
            Route::get('/print_rapports', 'getTarifaireHospitalisations');
        });
        Route::controller(AssurableController::class)->prefix('assurables')->group(function () {
            Route::post('/', 'store');
        });


        Route::controller(ConfigTblSousCategorieAntecedentController::class)->prefix('config_sous_categories_antecedents')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
        });
        Route::controller(CategorieAntecedentController::class)->prefix('categorie_antecedents')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::put('update_status/{id}/status/{status}', 'UpdateStatus');
        });











        Route::controller(OpsTblCertificatMedicalController::class)->prefix('ops_tbl_certificat_medicals')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::get('/client/{client_id}/', 'HistoriqueCertificatMedical');
        });
        Route::controller(OpsTblReferreMedicalController::class)->prefix('ops_tbl_referre_medicals')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::get('/client/{client_id}/', 'historiqueReferresMedicaux');
        });

        Route::controller(DiagnosticController::class)->prefix('diagnostics')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::get('/client/{client_id}/', 'historiqueDiagnostics');
        });
        Route::controller(ConfigTblTypeVisiteController::class)->prefix('config_tbl_type_visites')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::patch('/{id}/status', 'updateStatus');
        });

        Route::controller(NurseController::class)->prefix('nurses')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::patch('/{id}/status', 'updateStatus');
            Route::get('/export', 'export');
            Route::post('/import', 'import');

        });
        Route::controller(OpsTblMiseEnObservationHospitalisationController::class)->prefix('ops_tbl_mise_en_observation_hospitalisations')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::get('/rapport_consultation/{rapport_consultation_id}', 'historiqueByRapport');
            Route::get('/client/{client_id}/', 'historiqueMisesEnObservation');
        });


        Route::controller(ConfigSousCategorieDiagnosticController::class)->prefix('config_sous_categorie_diagnostics')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
        });

        Route::controller(BilanActeRendezVousController::class)->prefix('bilan_acte_rendez_vous')->group(function () {
            Route::get('/list', 'index');
            Route::post('/create', 'store');
            Route::get('/get_by_id/{id}', 'show');
            Route::put('/edit/{id}', 'update');
            Route::delete('/delete/{id}', 'destroy');
            Route::get('/actes-client/{client_id}', 'getHistoriqueActesClient');
            Route::get('/client/{client_id}', 'PrintRapport');
            Route::get('/bilan/{id}/rapport',  'showRapport');
        });

        Route::controller(StatistiqueController::class)->prefix('statistics')->group(function () {
            Route::get('/print_data', 'get_data');
            Route::get('clients_by_day',  'get_client_by_day');
            Route::get('reglements_by_day',  'get_reglemenets_by_day');
            Route::get('get_facture_by_assurances',  'get_facture_by_assurances');
            Route::get('examens_par_paillasse','etat_examens_par_paillasse');
            Route::get('/factures/assurance/en_cours', 'getFactureInProgressAssurance');
            Route::get('/print/assurance/facture_en_cours', 'print_FactureInProgress');

        });

        Route::apiResource('settings', SettingController::class);

        Route::prefix('reports')->group(function () {
            Route::controller(FacturationsController::class)->prefix('facturations')->group(function () {
                Route::get('/report-caisse', 'reportCaisse');
                Route::get('/prise-charge', 'priseCharge');
                Route::get('/examen-factures', 'examenFactures');
                Route::get('/prise-charge-in-progress', 'priseChargeInProgress');
                Route::get('/state-consultant-prescription', 'stateConsultantPrescription');
                Route::get('/factures-non-solde', 'facturesNonSolde');
            });
        });

        Route::apiResource('kb-prelevements', KbPrelevementController::class);

        Route::apiResource('analysis-techniques', AnalysisTechniqueController::class);

        Route::apiResource('technique-exams', TechniqueExamController::class);

        Route::apiResource('type-prelevements', TypePrelevementController::class);

        Route::apiResource('element-results', ElementResultController::class);

        Route::apiResource('type-results', TypeResultController::class);

        Route::apiResource('family-exams', FamilyExamController::class);

        Route::apiResource('sub-family-exams', SubFamilyExamController::class);

        Route::apiResource('paillasses', PaillasseController::class);

        Route::apiResource('tube-prelevements', TubePrelevementController::class);

        Route::apiResource('groupe-populations', GroupePopulationController::class);

        Route::get('/examens/print_rapports', [ExamenController::class, 'PrintTarifaireActes']);
        Route::get('examens/print_tarifaire_assurance/{quotationId}', [ExamenController::class, 'PrintTarifaireActesBy_Assurance']);
        Route::get('examens/print_tarifaire_paillasse/{paillasesId?}', [ExamenController::class, 'PrintTarifaireActesBy_Paillasse']);
        Route::get('exports_all_examns_in_excel', [ExamenController::class, 'export_in_excel']);
        Route::apiResource('examens', ExamenController::class);


        Route::post('/prelevements/{examen}/{prestation}', [ExamenController::class, 'prelevement']);
        Route::post('/prelevements', [ExamenController::class, 'prelevementAll']);
        Route::delete('/prelevements/{prestation}/{examen}/cancel', [ExamenController::class, 'cancelPrelevement']);


        Route::apiResource('element-paillasses', ElementPaillasseController::class)->only(['index', 'destroy']);

        Route::post('/prestations/examens/status', [ResultController::class, 'status']);
        Route::post('/prestations/examens/validate', [ResultController::class, 'validate']);
        Route::post('/results/examens/cancel', [ResultController::class, 'cancel']);
        Route::apiResource('results', ResultController::class)->only(['store', 'index']);
        Route::get('/prestations/deleted/print', [PrestationController::class, 'print_deleted_prestations']);


        Route::get('/get_all_prestations_type', [ConsultantPrestationShareController::class, 'get_all_prestations_type']);
        Route::post('/save_commisions_for_consultants', [ConsultantPrestationShareController::class, 'save_commisions_for_consultants']);
        Route::get('commissions/paiements', [ConsultantPrestationShareController::class, 'get_all_paiement_for_consultants']);
        Route::post('commissions/paiement', [ConsultantPrestationShareController::class, 'store_paiement_consultant']);
        Route::post('commissions/store_paiement_consultant_before_center', [ConsultantPrestationShareController::class, 'store_paiement_consultant_before_center']);
        Route::get('commissions/consultants_paid', [ConsultantPrestationShareController::class, 'get_consultant_paid']);
        Route::get('commissions/consultants_not_paid', [ConsultantPrestationShareController::class, 'get_consultant_not_paid']);
        Route::get('prestations_by_types', [StatistiqueController::class, 'statsPrestationsParType']);


        Route::apiResource('accounts_payments', PaymentAccountController::class);
        Route::patch('accounts_payments/{id}/is_active', [PaymentAccountController::class, 'updateStatus']);
        Route::get('get_account_payment_status', [\App\Http\Controllers\PaymentAccountController::class, 'get_account_payment_status']);

        Route::post('/reports/prestations', [\App\Http\Controllers\GlobalReportController::class, 'sendPrestationsReport']);


        Route::get('system_config', [AuthenticatedSessionController::class, 'getSystemConfig']);
        Route::post('inactivity_pause', [AuthenticatedSessionController::class, 'triggerInactivityPause']);

        Route::apiResource('cat-predefined-lists', CatPredefinedListController::class);
        Route::get('predefined-lists', [CatPredefinedListController::class, 'predefinedLists']);

        Route::post('/change-status-print', [PrestationController::class, 'statusExamen']);


        Route::get('rapports/factures_reglees', [PrestationController::class, 'get_facture_paid_by_day']);
        Route::get('rapports/get_facture_by_users', [PrestationController::class, 'get_facture_by_users']);
        Route::get('rapports/get_facture_by_patient', [PrestationController::class, 'get_facture_by_patient']);
        Route::get('rapports/get_facture_by_visit_type', [PrestationController::class, 'get_facture_by_visit_type']);

        Route::post('/upload-data', UploadExistingDataController::class);

        Route::post('/import-configs-asc', function (Request $request) {
            $request->validate([
                'file' => 'required|file|mimes:csv,xlsx,xls',
            ]);
            Excel::import(new ImportConfigASC(), $request->file('file'));
            return response()->json(['message' => 'Data imported successfully.']);
        });

        Route::post('/import-predefined-list', function (Request $request) {
            $request->validate([
                'file' => 'required|file|mimes:csv,xlsx,xls',
            ]);
            Excel::import(new ImportPredefinedList(), $request->file('file'));
            return response()->json(['message' => 'Data imported successfully.']);
        });

        Route::post('/import-associate-client', function (Request $request) {
            $request->validate([
                'file' => 'required|file|mimes:csv,xlsx,xls',
            ]);
            Excel::import(new ImportAssociateClient(), $request->file('file'));
            return response()->json(['message' => 'Data imported successfully.']);
        });
    });
});
