<?php
declare(strict_types=1);
putenv('API_REQUIRE_TOKEN=0');

/**
 * v0.1.0 自检：语法 / 文件 / 类 / 组件 / 路由 / manifest / 旧代码存在性。
 * 用法：php platform/bin/verify.php
 * 退出码 0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

putenv('AUTH_SOURCE=demo');
ob_start();

$pass = 0;
$fail = 0;
$warn = 0;
$failures = [];

function ok(string $name, string $detail = ''): void
{
    global $pass;
    $pass++;
    echo "  PASS  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
}

function bad(string $name, string $detail = ''): void
{
    global $fail, $failures;
    $fail++;
    $failures[] = $name . ($detail !== '' ? ': ' . $detail : '');
    echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
}

function warn(string $name, string $detail = ''): void
{
    global $warn;
    $warn++;
    echo "  WARN  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
}

echo '格物致知 platform v' . APP_VERSION . ' · verify' . PHP_EOL;
echo 'PHP ' . PHP_VERSION . ' · ' . date('c') . PHP_EOL . PHP_EOL;

// 1. 环境
echo '[1/7] 环境' . PHP_EOL;
version_compare(PHP_VERSION, '8.2.0', '>=') ? ok('PHP >= 8.2') : bad('PHP >= 8.2', PHP_VERSION);
is_dir(PLATFORM_PATH) ? ok('platform 目录存在') : bad('platform 目录存在');
is_dir(MATERIAL_PATH . '/.git') ? ok('旧仓库 .git 存在（未动）') : warn('旧仓库 .git 不存在');

// 2. 必需文件
echo '[2/7] 必需文件' . PHP_EOL;
$required = [
    'public/index.php',
    'public/router.php',
    'public/assets/css/app.css',
    'public/assets/js/app.js',
    'public/assets/js/trade.js',
    'app/bootstrap.php',
    'app/Router.php',
    'app/Api.php',
    'app/ApiException.php',
    'app/Security/Auth.php',
    'app/Security/Rbac.php',
    'app/Security/LoginThrottle.php',
    'app/Security/MerchantContext.php',
    'app/Security/ApiAuthException.php',
    'app/Security/ApiAuth.php',
    'app/Security/ApiRateLimiter.php',
    'app/Infra/Database.php',
    'app/Repository/MaterialRepository.php',
    'app/Repository/DemoMaterialRepository.php',
    'app/Repository/PdoMaterialRepository.php',
    'app/Repository/PdoListingRepository.php',
    'app/Repository/PdoListingWriter.php',
    'app/Repository/PdoListingReview.php',
    'app/Repository/PdoSellerListingRepository.php',
    'app/Repository/CatalogRepositoryFactory.php',
    'app/Repository/PdoAuthRepository.php',
    'app/Repository/PdoReviewRepository.php',
    'app/Repository/PdoCreditRepository.php',
    'app/Repository/PdoStoreRepository.php',
    'app/Repository/PdoCommerceRepository.php',
    'app/Repository/PdoMerchantKycRepository.php',
    'app/Repository/PdoMaterialImageRepository.php',
    'app/Repository/PdoSandboxPaymentRepository.php',
    'app/Repository/PdoCommissionRuleRepository.php',
    'app/Repository/PdoCategoryCatalogRepository.php',
    'app/Repository/PdoLegacyPartRepository.php',
    'app/Repository/ApiTokenRepository.php',
    'app/Repository/OrderRepository.php',
    'app/Repository/PdoOrderRepository.php',
    'database/dev-schema.sql',
    'database/014_category_catalog.sql',
    'database/015_legacy_parts.sql',
    'database/016_supply_chain_core.sql',
    'database/017_supply_quote.sql',
    'database/018_material_alternative.sql',
    'database/019_shortage.sql',
    'database/020_forecast.sql',
    'database/021_allocation.sql',
    'database/022_contract.sql',
    'database/023_bom_version.sql',
    'app/Repository/PdoSupplyChainRepository.php',
    'app/Domain/SupplyChainService.php',
    'app/Repository/PdoBuyerCrmRepository.php',
    'app/Domain/BuyerCrmService.php',
    'app/Repository/PdoSupplierRepository.php',
    'app/Domain/SupplierService.php',
    'database/024_buyer_crm.sql',
    'database/025_supplier_master.sql',
    'database/026_material_master.sql',
    'database/027_db_optimization_indexes.sql',
    'database/028_db_summary_views.sql',
    'database/031_second_index_batch.sql',
    'database/032_commercial_enterprise.sql',
    'database/033_commercial_fallback.sql',
    'database/034_finance_scope.sql',
    'app/Repository/PdoFinanceRepository.php',
    'database/035_distributed_outbox.sql',
    'app/Repository/OutboxRepository.php',
    'database/036_idempotent_inbox.sql',
    'app/Repository/IdempotentConsumer.php',
    'database/037_durable_saga.sql',
    'app/Repository/SagaCoordinator.php',
    'app/Data/ReadWriteRouter.php',
    'app/Data/ShardRouter.php',
    'app/Data/CircuitBreaker.php',
    'app/Data/DataConsistencyChecker.php',
    'database/038_query_indexes.sql',
    'app/Data/QueryPlanAuditor.php',
    'app/Data/ArchivePlanner.php',
    'database/039_lead_model.sql',
    'database/040_enterprise_material_flow.sql',
    'database/041_messaging.sql',
    'database/042_message_management.sql',
    'database/043_supply_followup.sql',
    'database/044_inventory_planning.sql',
    'database/045_service_tickets.sql',
    'database/046_realtime_presence.sql',
    'database/047_universal_comments.sql',
    'database/048_file_management.sql',
    'database/049_task_planning.sql',
    'database/050_audit_chain.sql',
    'database/051_search_index.sql',
    'database/052_recommendation_events.sql',
    'database/053_payment_refund_semantics.sql',
    'database/054_payment_hardening.sql',
    'app/Repository/PdoRecommendationEventRepository.php',
    'app/Repository/PdoSearchIndexRepository.php',
    'app/Repository/PdoAuditChainRepository.php',
    'app/Data/TaskPlanner.php',
    'app/Data/RevenueEngine.php',
    'app/Data/AdAuctionEngine.php',
    'app/Data/DataSubscriptionEngine.php',
    'app/Data/ChannelRevenueEngine.php',
    'app/Data/PricingExperimentEngine.php',
    'app/Data/DataWarehouseEngine.php',
    'app/Data/DataWarehouseEtlEngine.php',
    'app/Data/SearchRankingEngine.php',
    'app/Data/SearchQueryParser.php',
    'app/Data/SearchOptimization2000.php',
    'app/Data/ScaleApiFacade.php',
    'app/Data/SitemapBuilder.php',
    'app/Data/SearchResultCache.php',
    'app/Data/SearchCacheInvalidator.php',
    'framework/SafeIo.php',
    'app/Repository/PdoSearchRepository.php',
    'bin/search-optimization.php',
    'tests/search-query-parser.php',
    'tests/search-repository.php',
    'tests/search-optimization-2000.php',
    'app/Data/RecommendationEngine.php',
    'app/Data/OpsAssistantEngine.php',
    'app/Data/SupportAssistantEngine.php',
    'app/Data/SmartSelectionEngine.php',
    'app/Data/SupplierRiskEngine.php',
    'app/Data/PaymentGatewayRouter.php',
    'app/Data/RefundEngine.php',
    'app/Data/PaymentSecurityEngine.php',
    'app/Data/LogisticsRatingEngine.php',
    'app/Data/CarrierGateway.php',
    'app/Data/ReverseLogisticsEngine.php',
    'app/Data/MultiWarehouseAllocator.php',
    'app/Data/FinancialStatementsEngine.php',
    'app/Data/OrderLifecycleService.php',
    'app/Data/PaymentWebhookService.php',
    'app/Data/SandboxPaymentChannel.php',
    'app/Data/PaymentChannelSpi.php',
    'app/Data/PayoutService.php',
    'app/Data/PaymentRefundService.php',
    'app/Repository/PdoReconciliationRepository.php',
    'app/Repository/PdoShardRegistryRepository.php',
    'app/Repository/PdoSellerOrderReadModelRepository.php',
    'app/Domain/CapacityService.php',
    'app/Domain/SearchEvaluator.php',
    'app/Domain/MaterialArchiveService.php',
    'app/Domain/MaterialCatalogService.php',
    'app/Domain/MemberRiskService.php',
    'app/Data/ScaleResourceApi.php',
    'app/Domain/MaterialImportOpsService.php',
    'app/Domain/MemberDirectoryService.php',
    'app/Domain/DeliveryReportService.php',
    'app/Domain/WorkbenchService.php',
    'app/Domain/SecurityComplianceService.php',
    'app/Domain/InventoryFulfilmentService.php',
    'app/Domain/TradeQuoteService.php',
    'app/Domain/SearchAdminService.php',
    'app/Repository/PdoLedgerRepository.php',
    'app/Repository/PdoPaymentCallbackRepository.php',
    'app/Data/ProjectPortfolioEngine.php',
    'app/Data/KeyRotationEngine.php',
    'app/Data/UploadSecurityEngine.php',
    'app/Data/AuditChainEngine.php',
    'app/Data/TenantIsolationEngine.php',
    'app/Data/PermissionMatrixEngine.php',
    'app/Data/RealtimeGateway.php',
    'app/Data/PresenceCache.php',
    'app/Data/PasswordRotationEngine.php',
    'app/Data/AlertEngine.php',
    'app/Data/DatabaseCapabilityEngine.php',
    'app/Data/EntityInteractionService.php',
    'app/Data/EmojiCatalog.php',
    'views/components/interaction-bar.php',
    'views/components/comment-composer.php',
    'views/components/reply-composer.php',
    'views/components/emoji-dialog.php',
    'views/components/comment-items.php',
    'database/057_entity_interactions.sql',
    'database/058_schema_audit_registries.sql',
    'database/059_schema_constraint_hardening.sql',
    'database/060_comment_idempotency.sql',
    'database/061_party_scale.sql',
    'database/062_material_scale.sql',
    'app/Domain/GlobalId.php',
    'app/Data/ScaleShardMap.php',
    'app/Domain/PartyRole.php',
    'app/Repository/PdoPartyRepository.php',
    'app/Domain/MaterialCapacityPlanner.php',
    'app/Data/CrossShardJoinPlan.php',
    'bin/build-scale-plan-10000.php',
    'bin/scale-plan-status.php',
    'bin/scale-plan-mark.php',
    'views/pages/scale.php',
    'tests/party-scale.php',
    'database/063_party_kyc_member.sql',
    'database/064_material_ops.sql',
    'app/Domain/EnterpriseKyc.php',
    'app/Domain/PartyAccessPolicy.php',
    'app/Repository/PdoEnterprise360Repository.php',
    'app/Domain/MaterialPartitionPlanner.php',
    'app/Data/MaterialImportPlanner.php',
    'app/Domain/MaterialDedupKey.php',
    'app/Repository/PdoMaterialScaleRepository.php',
    'app/Domain/SearchDocBuilder.php',
    'app/Data/SearchSyncPlan.php',
    'tests/enterprise-360.php',
    'tests/material-scale-ops.php',
    'tests/search-sync.php',
    'database/065_party_invitation.sql',
    'app/Data/ConsistentHashRing.php',
    'app/Domain/CursorPaginator.php',
    'app/Data/OrderShardRouter.php',
    'app/Domain/PiiMasker.php',
    'app/Domain/SloBudgetCalculator.php',
    'app/Domain/MaterialQualityRules.php',
    'app/Data/MaterialImportSession.php',
    'app/Data/SearchBulkBuilder.php',
    'app/Domain/FacetAggregator.php',
    'app/Domain/SearchSuggestionBuilder.php',
    'app/Data/SearchSuggestionPageData.php',
    'views/pages/search-suggest.php',
    'docs/SEARCH-SUGGEST.md',
    'tests/batch16-search-suggest.php',
    'app/Repository/PdoEnterpriseDirectoryRepository.php',
    'app/Domain/EnterpriseDirectoryService.php',
    'app/Data/EnterpriseDirectoryApi.php',
    'app/Data/EnterpriseDirectoryPageData.php',
    'docs/ENTERPRISE-DIRECTORY.md',
    'tests/batch16-enterprise-directory.php',
    'database/067_store_product_directory.sql',
    'app/Repository/PdoStoreProductDirectoryRepository.php',
    'app/Domain/StoreProductDirectoryService.php',
    'app/Data/StoreProductDirectoryApi.php',
    'app/Data/StoreProductDirectoryPageData.php',
    'docs/STORE-PRODUCT-DIRECTORY.md',
    'tests/batch16-store-products.php',
    'app/Repository/PdoPartyInvitationRepository.php',
    'app/Domain/EnterpriseKycService.php',
    'bin/check-cross-shard-sql.php',
    'bin/scale-metrics.php',
    'tests/scale-infra.php',
    'tests/material-quality.php',
    'tests/search-scale.php',
    'tests/party-invitation.php',
    'app/Domain/PartyRoleActivationService.php',
    'app/Repository/PdoMaterialPartitionPlanRepository.php',
    'app/Data/SearchSyncService.php',
    'app/Domain/SearchDegradationPolicy.php',
    'app/Domain/RfqShardPolicy.php',
    'app/Domain/InventoryReservationGuard.php',
    'app/Domain/RoleWorkbench.php',
    'app/Domain/ExportGuard.php',
    'app/Domain/CapacityAlertRules.php',
    'views/pages/workbench.php',
    'tests/party-activation.php',
    'tests/wave3-ops.php',
    'app/Domain/WorkbenchPageData.php',
    'app/Domain/ViewportBudget.php',
    'app/Domain/MaterialDedupReviewService.php',
    'app/Data/MaterialImportPipeline.php',
    'app/Data/SearchBulkSender.php',
    'app/Domain/SearchEventLogger.php',
    'app/Domain/RfqQuoteReadModel.php',
    'app/Data/ReservationBatchPlanner.php',
    'app/Domain/QueryPlanRules.php',
    'app/Domain/RestoreDrillPlan.php',
    'tests/wave4-workbench.php',
    'tests/wave4-scale.php',
    'app/Domain/NotificationTemplate.php',
    'app/Domain/KycReviewPageData.php',
    'app/Domain/DedupReviewPageData.php',
    'app/Domain/SearchCachePolicy.php',
    'app/Data/OpenSearchClient.php',
    'app/Domain/QuoteComparisonPageData.php',
    'app/Data/AlertSink.php',
    'views/pages/admin-kyc-review.php',
    'views/pages/admin-dedup.php',
    'views/pages/quote-compare.php',
    'docs/ONCALL-RUNBOOK-SCALE.md',
    'tests/wave5-pages.php',
    'tests/wave5-ops.php',
    'database/066_notification_outbox.sql',
    'app/Data/NotificationQueue.php',
    'app/Data/AlertNotifier.php',
    'app/Data/MaterialImportRehearsal.php',
    'app/Domain/MaterialMergePlan.php',
    'app/Data/SearchPageData.php',
    'app/Data/OrderShardGateway.php',
    'app/Data/ReservationReleaseRunner.php',
    'app/Data/CiGuardChecklist.php',
    'bin/release-expired-reservations.php',
    'bin/ci-guards.php',
    'views/pages/ops-capacity.php',
    'tests/wave6-notify.php',
    'tests/wave6-scale.php',
    'app/Data/NotificationWorker.php',
    'app/Domain/InvitationStatusBoard.php',
    'app/Data/RateLimitedFetcher.php',
    'app/Data/ImportResumeGuard.php',
    'app/Domain/SearchQualityEvaluator.php',
    'app/Domain/SellerOrderReadModel.php',
    'app/Data/InventoryAlertBatch.php',
    'app/Data/QueryAuditReport.php',
    'app/Data/CapacityReportBuilder.php',
    'bin/inventory-alert-batch.php',
    'bin/query-audit-report.php',
    'bin/scale-capacity-report.php',
    'tests/wave7-ops.php',
    'app/Data/MailGateway.php',
    'app/Data/NotificationDrill.php',
    'app/Data/ImportLimitDrill.php',
    'app/Domain/SearchQualityGate.php',
    'app/Data/SellerOrderSyncConsumer.php',
    'app/Domain/InventoryAlertPolicy.php',
    'app/Data/QueryAuditTrend.php',
    'app/Data/CapacityReportArchive.php',
    'app/Domain/SloReleaseGate.php',
    'tests/wave8-ops.php',
    'app/Data/NotificationReceipt.php',
    'app/Data/ImportRunGuard.php',
    'app/Data/SearchPageProvider.php',
    'app/Data/InventoryAlertNotifier.php',
    'bin/release-gate.php',
    'tests/wave9-ops.php',
    'bin/notification-worker.php',
    'bin/material-import-run.php',
    'bin/search-quality-report.php',
    'bin/inventory-alert-push.php',
    'app/Domain/SellerOrderPageData.php',
    'tests/wave10-ops.php',
    'app/Data/NotificationBoard.php',
    'app/Data/StagingSourceAdapter.php',
    'app/Data/AlertGateLink.php',
    'bin/query-audit-trend.php',
    'views/pages/seller-orders.php',
    'tests/wave11-ops.php',
    'app/Data/StagingImportDrill.php',
    'tests/wave12-ops.php',
    'tests/wave13-ops.php',
    'bin/query-audit-weekly.php',
    'tests/wave14-ops.php',
    'bin/build-wave-queue.php',
    'bin/wave-execute.php',
    'docs/SCALE-WAVE-QUEUE.md',
    'storage/wave-queue/remaining-waves.csv',
    'bin/db-capability-seed.php',
    'bin/db-capability-worker.php',
    'bin/db-identity.php',
    'app/Domain/RecordIdentity.php',
    'tests/record-identity.php',
    'docs/DB-UUID-DATETIME-PLAN.md',
    'docs/DB-PHP-CONSISTENCY-REPORT.md',
    'bin/db-php-consistency.php',
    'bin/db-migrations-apply.php',
    'tests/db-php-consistency.php',
    'bin/db-task-distribute.php',
    'bin/agent-team-boot.php',
    'config/agent-team.json',
    'database/055_db_capability.sql',
    'database/056_db_capability_indexes.sql',
    'app/Repository/PdoTaskRepository.php',
    'app/Repository/PdoSalesOrderRepository.php',
    'app/Repository/PdoPaymentSettlementRepository.php',
    'app/Repository/PdoInventoryReservationRepository.php',
    'app/Repository/MigrationLedger.php',
    'app/Storage/LocalFileStorage.php',
    'app/Domain/FilePolicy.php',
    'app/Domain/FilePreview.php',
    'app/Domain/MaterialDatasheet.php',
    'app/Repository/MaterialDatasheetRepository.php',
    'views/pages/file-view.php',
    'views/pages/file-edit.php',
    'views/pages/datasheet.php',
    'views/components/material-datasheet-panel.php',
    'tests/material-datasheet.php',
    'docs/MATERIAL-DATASHEET.md',
    'app/Repository/PdoFileRepository.php',
    'tests/file-management-e2e.php',
    'tests/file-preview-browser.php',
    'tests/file-preview-browser.mjs',
    'public/assets/js/file-preview.js',
    'docs/FILE-PREVIEW-CLOSE.md',
    'app/Repository/PdoCommentRepository.php',
    'app/Repository/PdoPresenceRepository.php',
    'bin/scale-model.php',
    'app/Repository/PdoServiceTicketRepository.php',
    'bin/system-audit.php',
    'bin/backup-create.php',
    'bin/backup-offsite.php',
    'bin/rollback-plan.php',
    'bin/failure-drill.php',
    'bin/load-test.php',
    'bin/openapi-audit.php',
    'bin/delete-guard.php',
    'bin/dw-etl.php',
    'bin/capacity-report.php',
    'bin/runbook.php',
    'bin/permission-audit.php',
    'bin/csrf-audit.php',
    'app/Data/InventoryForecastEngine.php',
    'app/Data/CostModel.php',
    'app/Repository/PdoInventoryForecastRepository.php',
    'app/Repository/PdoSupplyFollowupRepository.php',
    'app/Repository/PdoMessagingRepository.php',
    'app/Data/ApiGateway.php',
    'app/Data/MetricsRegistry.php',
    'app/Data/DegradationManager.php',
    'app/Data/AuditTrail.php',
    'app/Data/AccessControl.php',
    'app/Data/TenantGuard.php',
    'app/Data/SecretBox.php',
    'app/Data/BackpressureQueue.php',
    'app/Repository/PdoEnterpriseMaterialRepository.php',
    'app/Repository/PdoLeadRepository.php',
    'app/Data/VersionedCache.php',
    'app/Data/DataTierPlanner.php',
    'app/Data/WarehouseAllocator.php',
    'app/Data/PricingEngine.php',
    'app/Data/ProjectTaskBoard.php',
    'app/Data/RndDeliveryEngine.php',
    'app/Data/RndDemoData.php',
    'app/Data/RndPageData.php',
    'app/Repository/PdoRndRepository.php',
    'database/127_rnd_management.sql',
    'views/pages/rnd.php',
    'views/pages/rnd-projects.php',
    'views/pages/rnd-project-detail.php',
    'views/pages/rnd-requirements.php',
    'views/pages/rnd-defects.php',
    'views/pages/rnd-iterations.php',
    'views/pages/rnd-releases.php',
    'views/pages/rnd-metrics.php',
    'views/components/rnd-tabs.php',
    'views/components/rnd-demo-banner.php',
    'tests/rnd-domain.php',
    'tests/rnd-repository.php',
    'tests/rnd-pages.php',
    'docs/RND-MANAGEMENT-SYSTEM.md',
    'docs/RND-DATA-MODEL.md',
    'docs/RND-TEST-MATRIX.md',
    'docs/RND-ARCHITECTURE-REVIEW.md',
    'docs/RND-ENTERPRISE-SYSTEM.md',
    'docs/RND-INDUSTRY-LIFECYCLE.md',
    'docs/RND-DISCIPLINE-MATRIX.md',
    'app/Data/RndIndustryTemplates.php',
    'app/Data/RndProgramEngine.php',
    'app/Data/RndProgramPageData.php',
    'app/Data/RndIntegrationService.php',
    'app/Repository/PdoRndProgramRepository.php',
    'database/128_rnd_enterprise.sql',
    'database/129_rnd_final_item.sql',
    'views/pages/rnd-programs.php',
    'views/pages/rnd-program-detail.php',
    'views/pages/rnd-disciplines.php',
    'views/pages/rnd-integration.php',
    'views/pages/rnd-final-items.php',
    'views/components/rnd-program-tabs.php',
    'docs/RND-NOTEBOOK-ODM.md',
    'docs/RND-DATA-MODEL-ODM.md',
    'tests/rnd-program-domain.php',
    'tests/rnd-program-repository.php',
    'tests/rnd-program-pages.php',
    'tests/rnd-v2-integration.php',
    'tests/rnd-final-items-pages.php',
    'tests/rnd-final-items-integration.php',
    'tests/rnd-final-items-db-e2e.php',
    'app/Data/LaptopNpiTemplates.php',
    'app/Data/LaptopNpiEngine.php',
    'app/Data/LaptopNpiPageData.php',
    'app/Repository/PdoLaptopNpiRepository.php',
    'database/130_laptop_npi.sql',
    'views/pages/laptop-npi.php',
    'views/pages/laptop-npi-programs.php',
    'views/pages/laptop-npi-program-detail.php',
    'views/pages/laptop-npi-templates.php',
    'views/pages/laptop-npi-readiness.php',
    'views/pages/laptop-npi-knowledge.php',
    'views/pages/laptop-npi-integration.php',
    'views/components/laptop-npi-tabs.php',
    'docs/LAPTOP-NPI-INDUSTRY-RESEARCH.md',
    'docs/LAPTOP-NPI-REQUIREMENTS.md',
    'docs/LAPTOP-NPI-ARCHITECTURE.md',
    'docs/LAPTOP-NPI-GLOBAL-ADAPTATION.md',
    'docs/LAPTOP-NPI-PLAYBOOKS.md',
    'docs/LAPTOP-NPI-DATA-MODEL.md',
    'tests/laptop-npi-domain.php',
    'tests/laptop-npi-repository.php',
    'tests/laptop-npi-pages.php',
    'tests/laptop-npi-integration.php',
    'docs/LAPTOP-NPI-TEST-MATRIX.md',
    'docs/RND-TEST-MATRIX.md',
    'docs/RND-ARCHITECTURE-REVIEW.md',
    'app/Data/ShipmentTracker.php',
    'app/Data/PaymentReconciliation.php',
    'app/Data/CreditTermsEngine.php',
    'app/Data/AfterSalesService.php',
    'app/Data/GeneralLedger.php',
    'app/Data/EnterpriseSearchIndexer.php',
    'app/Data/InventoryValuation.php',
    'app/Data/InvoiceTaxEngine.php',
    'app/Data/AnalyticsSnapshot.php',
    'app/Data/SubscriptionEngine.php',
    'app/Data/RfqEngine.php',
    'app/Data/SupplierQualification.php',
    'app/Data/PartyTiering.php',

    'app/Repository/PdoEnterpriseRepository.php',
    'app/Repository/PdoMaterialMasterRepository.php',
    'app/Domain/MaterialMasterService.php',
    'bin/dev-db.php',
    'app/Storage/Storage.php',
    'app/Storage/LocalStorage.php',
    'app/Storage/ImageStorage.php',
    'app/Storage/LocalImageStorage.php',
    'app/Storage/ImageUploadService.php',
    'app/Storage/BomUploadService.php',
    'framework/components/CuiFileDrop.php',
    'config/database.php',
    'config/category-pages.php',
    'bin/db-check.php',
    'app/Data/DemoData.php',
    'app/Domain/StateMachine.php',
    'app/Domain/Pricing.php',
    'app/Domain/BomMatcher.php',
    'app/Domain/BomCsvParser.php',
    'app/Domain/OrderService.php',
    'app/Domain/SettlementService.php',
    'app/Domain/OrderStore.php',
    'app/Domain/OrderPresenter.php',
    'app/Domain/CatalogDetailPresenter.php',
    'app/Domain/CreditScoring.php',
    'app/Domain/ReviewPolicy.php',
    'app/Domain/CreditHistory.php',
    'app/Domain/FieldMapping.php',
    'app/Domain/MaterialCategory.php',
    'app/Domain/LegacyPartClassifier.php',
    'app/Domain/CommissionCalculator.php',
    'app/Domain/PaymentService.php',
    'app/Domain/LedgerService.php',
    'app/Domain/LegacyPaymentCallbackService.php',
    'app/Domain/IdempotencyStore.php',
    'app/Domain/ReconciliationService.php',
    'app/Domain/SqlMigrationInspector.php',
    'app/Domain/MigrationRunner.php',
    'bin/migration-audit.php',
    'bin/migration-plan.php',
    'bin/migration-run.php',
    'bin/db-status.php',
    'bin/release-check.php',
    'bin/backfill-rnd-final-items.php',
    'bin/seed-auth.php',
    'bin/seed-api-token.php',
    'bin/healthcheck.php',
    'bin/db-backup.php',
    'bin/schema-rebuild.php',
    'bin/status.php',
    'deploy/nginx.conf.example',
    'deploy/php-fpm-pool.conf.example',
    'deploy/README.md',
    'tests/run.php',
    'tests/bom.php',
    'tests/trade.php',
    'tests/finance.php',
    'tests/order-repo.php',
    'tests/order-presenter.php',
    'tests/listing-repo.php',
    'tests/listing-writer.php',
    'tests/credit.php',
    'tests/storefront.php',
    'tests/comment-tree.php',
    'tests/review-reply.php',
    'tests/review-policy.php',
    'tests/review-moderation.php',
    'tests/credit-history.php',
    'tests/merchant-kyc.php',
    'tests/image-upload.php',
    'tests/data-isolation.php',
    'tests/field-mapping.php',
    'tests/payment-sandbox.php',
    'tests/commission.php',
    'tests/category-pages.php',
    'tests/category-admin.php',
    'tests/legacy-parts.php',
    'tests/automation-queue.php',
    'tests/api-auth.php',
    'tests/a11y.php',
    'tests/migration-extended.php',
    'tests/regression.php',
    'tests/reputation-live.php',
    'tests/listing-review.php',
    'tests/seller-listings.php',
    'tests/catalog-source.php',
    'tests/catalog-detail.php',
    'tests/perf.php',
    'tests/security.php',
    'tests/deploy.php',
    'tests/listing-repo-live.php',
    'tests/payment-callback.php',
    'tests/migration.php',
    'tests/migration-runner.php',
    'tests/db-live.php',
    'framework/Cui.php',
    'framework/CuiHtml.php',
    'framework/CuiLayout.php',
    'framework/CuiPage.php',
    'framework/CuiSidebar.php',
    'framework/CuiBottomNav.php',
    'framework/CuiHeader.php',
    'framework/components/CuiButton.php',
    'framework/components/CuiTable.php',
    'framework/components/CuiField.php',
    'views/pages/home.php',
    'views/pages/search.php',
    'views/pages/detail.php',
    'views/pages/bom.php',
    'views/pages/quote.php',
    'views/pages/order.php',
    'views/pages/seller.php',
    'views/pages/qc.php',
    'views/pages/pda.php',
    'views/pages/admin.php',
    'views/pages/settlement.php',
    'views/pages/ui.php',
    'views/pages/trace.php',
    'views/pages/shops.php',
    'views/pages/shop.php',
    'views/pages/admin-credits.php',
    'views/pages/seller-kyc.php',
    'views/pages/admin-kyc.php',
    'views/pages/seller-images.php',
    'views/pages/admin-payments.php',
    'views/pages/admin-commission.php',
    'views/pages/category.php',
    'views/pages/admin-category-quality.php',
    'views/pages/admin-categories.php',
    'views/pages/legacy-parts.php',
    'views/pages/admin-api-tokens.php',
    'views/pages/login.php',
    'views/pages/error.php',
    'docs/BASELINE.md',
    'docs/ROLLBACK.md',
    'docs/GIT-WORKFLOW.md',
    'docs/TRACEABILITY.md',
    'docs/BUSINESS-ALIGNMENT.md',
    'docs/CLOSURE-REPORT.md',
    'docs/API.md',
    'tests/api.php',
    'tests/db.php',
    'tests/auth.php',
    'tests/auth-db.php',
    'tests/auth-db-live.php',
    'tests/throttle.php',
    'tests/upload.php',
    'tests/pdo.php',
    'tests/e2e.php',
    'docs/DATA-LAYER.md',
    'docs/RBAC.md',
    'docs/BOM-PARSER.md',
    'docs/UPLOAD.md',
    'docs/E2E.md',
    'docs/TRADE.md',
    'docs/FINANCE.md',
    'docs/PAYMENT-CALLBACK.md',
    'docs/MIGRATION.md',
    'docs/MIGRATION-REHEARSAL.md',
    'docs/MIGRATION-RUNNER.md',
    'docs/MIGRATION-EXECUTION.md',
    'docs/DB-STATUS.md',
    'docs/LISTING-REPOSITORY.md',
    'docs/CATALOG-SOURCE.md',
    'docs/SECURITY-PERF.md',
    'docs/ACCEPTANCE.md',
    'docs/RELEASE-CHECKLIST.md',
    'docs/RISK-REGISTER.md',
    'docs/AUTH-DB.md',
    'docs/STATUS.md',
    'docs/TEST-MATRIX.md',
    'docs/GIT-INTEGRITY.md',
    'docs/UI-QA.md',
    'docs/REPUTATION-PLAN.md',
    'docs/MERCHANT-KYC.md',
    'docs/IMAGE-UPLOAD.md',
    'docs/FIELD-MAPPING.md',
    'docs/PAYMENT-SANDBOX.md',
    'docs/COMMISSION.md',
    'docs/CATEGORY-PAGES.md',
    'docs/CATEGORY-OPS.md',
    'docs/CATEGORY-QA.md',
    'docs/CATEGORY-CLOSURE.md',
    'docs/MYSQL-25K-RUNBOOK.md',
    'docs/RESTORE-DRILL.md',
    'docs/PERMISSIONS.md',
    'docs/AUTOMATION-LOG.md',
    'docs/AUTOMATION-CLOSURE.md',
    'docs/PUSH-STATUS.md',
    'docs/CONTINUATION-QUEUE.md',
    'docs/AUTOMATION-DEFAULTS.md',
    'docs/HUMAN-INTERVENTION.md',
    'docs/HUMAN-DECISIONS.md',
    'docs/CATEGORY-TASK-QUEUE.md',
    'docs/API-AUTH.md',
    'docs/A11Y-PERF.md',
    'docs/APPLE-UI-KNOWLEDGE.md',
    'docs/UI-SKILL.md',
    'docs/UI-5000-QUEUE.md',
    'docs/BACKUP.md',
    'docs/MIGRATION-REBUILD.md',
    'docs/REGRESSION.md',
    'docs/10H-REVIEW.md',
    'docs/SELLER-REVIEW-FLOW.md',
    '.env.example',
    'bin/checkpoint.php',
    'bin/git-release.php',
    'docs/10H-PLAN.md',
    'README.md',
    'CHANGELOG.md',
    'database/068_search_event.sql',
    'database/069_search_degradation.sql',
    'app/Repository/PdoSearchEventRepository.php',
    'app/Domain/SearchAnalyticsService.php',
    'app/Data/SearchAnalyticsApi.php',
    'app/Data/SearchAnalyticsPageData.php',
    'views/pages/admin-search-analytics.php',
    'app/Repository/PdoSearchFallbackRepository.php',
    'app/Domain/SearchFallbackService.php',
    'app/Data/SearchFallbackApi.php',
    'app/Data/SearchDegradationPageData.php',
    'views/pages/admin-search-degradation.php',
    'app/Data/FileSearchCache.php',
    'app/Data/SearchCachePageData.php',
    'views/pages/admin-search-cache.php',
    'docs/SEARCH-ANALYTICS.md',
    'docs/SEARCH-DEGRADATION.md',
    'docs/SEARCH-CACHE-OPS.md',
    'tests/batch17-search-analytics.php',
    'tests/batch17-search-degradation.php',
    'tests/batch17-search-cache.php',
    'database/070_release_pipeline.sql',
    'app/Repository/PdoReleasePipelineRepository.php',
    'app/Domain/ReleasePipelineService.php',
    'app/Data/ReleasePipelineApi.php',
    'app/Data/ReleasePipelinePageData.php',
    'views/pages/admin-release-pipeline.php',
    'docs/RELEASE-PIPELINE.md',
    'tests/batch45-release-pipeline.php',
    'database/071_rollback_drill.sql',
    'app/Repository/PdoRollbackDrillRepository.php',
    'app/Domain/RollbackDrillService.php',
    'app/Data/RollbackDrillApi.php',
    'app/Data/RollbackDrillPageData.php',
    'views/pages/admin-rollback-drill.php',
    'docs/ROLLBACK-DRILL.md',
    'tests/batch45-rollback-drill.php',
    'database/072_purchase_requirement.sql',
    'app/Domain/ProcurementException.php',
    'app/Repository/PdoPurchaseRequirementRepository.php',
    'app/Domain/PurchaseRequirementService.php',
    'app/Data/PurchaseRequirementApi.php',
    'app/Data/PurchaseRequirementPageData.php',
    'views/pages/buyer-purchase-requirements.php',
    'database/073_rfq_quote.sql',
    'app/Repository/PdoRfqQuoteRepository.php',
    'app/Domain/RfqQuoteService.php',
    'app/Data/RfqQuoteApi.php',
    'app/Data/RfqQuotePageData.php',
    'views/pages/buyer-rfq-quotes.php',
    'database/074_price_comparison.sql',
    'app/Repository/PdoPriceComparisonRepository.php',
    'app/Domain/PriceComparisonService.php',
    'app/Domain/DegradationRefreshPolicy.php',
    'docs/PURCHASE-REQUIREMENT.md',
    'docs/RFQ-QUOTE.md',
    'docs/PRICE-COMPARISON.md',
    'tests/batch18-purchase-requirement.php',
    'tests/batch18-rfq-quote.php',
    'tests/batch18-price-comparison.php',
    'tests/batch18-degradation-interaction.php',
    'database/075_contract.sql',
    'app/Repository/PdoContractRepository.php',
    'app/Domain/ContractService.php',
    'app/Data/ContractApi.php',
    'app/Data/ContractPageData.php',
    'views/pages/buyer-contracts.php',
    'docs/CONTRACT.md',
    'tests/batch19-contract.php',
    'database/076_order_lifecycle.sql',
    'app/Repository/PdoOrderLifecycleRepository.php',
    'app/Domain/TradeOrderLifecycleService.php',
    'app/Data/OrderLifecycleApi.php',
    'docs/ORDER-LIFECYCLE.md',
    'tests/batch19-order.php',
    'app/Data/BuyerComparisonPageData.php',
    'views/pages/buyer-comparisons.php',
    'tests/batch19-price-comparison-page.php',
    'database/077_payment_intent.sql',
    'app/Repository/PdoPaymentIntentRepository.php',
    'app/Domain/PaymentIntentService.php',
    'app/Data/PaymentApi.php',
    'app/Data/PaymentPageData.php',
    'views/pages/buyer-payments.php',
    'docs/PAYMENT-INTENT.md',
    'tests/batch20-payment.php',
    'database/078_settlement_plan.sql',
    'app/Repository/PdoSettlementPlanRepository.php',
    'app/Domain/SettlementPlanService.php',
    'app/Data/SettlementPlanApi.php',
    'docs/SETTLEMENT-PLAN.md',
    'tests/batch20-settlement.php',
    'app/Data/BuyerOrderPageData.php',
    'views/pages/buyer-orders.php',
    'tests/batch20-order.php',
    'database/079_after_sales_case.sql',
    'app/Repository/PdoAfterSalesCaseRepository.php',
    'app/Domain/AfterSalesCaseService.php',
    'app/Data/AfterSalesCaseApi.php',
    'app/Data/AfterSalesPageData.php',
    'views/pages/buyer-after-sales.php',
    'docs/AFTER-SALES-CASE.md',
    'tests/batch21-after-sales.php',
    'database/080_credit_account.sql',
    'app/Repository/PdoCreditAccountRepository.php',
    'app/Domain/CreditAccountService.php',
    'app/Data/CreditAccountApi.php',
    'docs/CREDIT-ACCOUNT.md',
    'tests/batch21-credit-account.php',
    'app/Data/SettlementPageData.php',
    'views/pages/finance-settlements.php',
    'tests/batch21-settlement-page.php',
    'app/Data/CreditAccountPageData.php',
    'views/pages/finance-credit.php',
    'tests/batch22-credit-page.php',
    'database/081_trade_risk.sql',
    'app/Repository/PdoTradeRiskRepository.php',
    'app/Domain/TradeRiskService.php',
    'app/Data/TradeRiskApi.php',
    'app/Data/TradeRiskPageData.php',
    'views/pages/admin-risk-control.php',
    'docs/RISK-CONTROL.md',
    'tests/batch22-risk-control.php',
    'database/082_multi_warehouse_inventory.sql',
    'app/Repository/PdoMultiWarehouseRepository.php',
    'app/Domain/MultiWarehouseInventoryService.php',
    'app/Data/MultiWarehouseApi.php',
    'docs/MULTI-WAREHOUSE-INVENTORY.md',
    'tests/batch22-multi-warehouse.php',
];
foreach ($required as $rel) {
    // release 分支（无 tests/seed 资产）跳过测试与演示种子文件；ai-test 分支仍完整检查。
    if (!is_dir(PLATFORM_PATH . '/tests') && (str_starts_with($rel, 'tests/') || str_starts_with($rel, 'bin/seed-'))) {
        continue;
    }
    is_file(PLATFORM_PATH . '/' . $rel) ? ok($rel) : bad($rel);
}

// 3. PHP 语法（token_get_all TOKEN_PARSE）
echo '[3/7] PHP 语法' . PHP_EOL;
$it = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator(PLATFORM_PATH, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file): bool {
            $path = $file->getPathname();
            if (str_contains($path, DIRECTORY_SEPARATOR . 'releases' . DIRECTORY_SEPARATOR)) {
                return false;
            }
            if (str_contains($path, DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR)) {
                return false;
            }
            return true;
        }
    )
);
$phpCount = 0;
foreach ($it as $file) {
    if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $phpCount++;
    $source = (string) file_get_contents($file->getPathname());
    try {
        token_get_all($source, TOKEN_PARSE);
    } catch (ParseError $e) {
        bad('syntax ' . str_replace(PLATFORM_PATH . '/', '', $file->getPathname()), $e->getMessage());
    }
}
$phpCount > 0 ? ok('扫描 PHP 文件', (string) $phpCount) : bad('扫描 PHP 文件');

// 4. 类与组件
echo '[4/7] 类与组件' . PHP_EOL;
$classes = ['Cui', 'CuiHtml', 'CuiTheme', 'CuiIcon', 'CuiLayout', 'CuiPage', 'CuiHeader', 'CuiSidebar', 'CuiBottomNav', 'CuiButton', 'CuiBadge', 'CuiCard', 'CuiStat', 'CuiChips', 'CuiBreadcrumb', 'CuiPageHeader', 'CuiField', 'CuiTable', 'CuiEmpty', 'CuiProductCard', 'CuiMatchCard', 'CuiStepper', 'CuiUploader', 'CuiQcItem', 'CuiKpi', 'CuiRouter', 'DemoData', 'StateMachine', 'Pricing', 'BomMatcher', 'Api', 'ApiException', 'Database', 'MaterialRepository', 'DemoMaterialRepository', 'Auth', 'Rbac', 'BomCsvParser', 'Storage', 'LocalStorage', 'BomUploadService', 'CuiFileDrop', 'PdoMaterialRepository', 'PdoListingRepository', 'PdoListingWriter', 'PdoListingReview', 'PdoSellerListingRepository', 'CatalogRepositoryFactory', 'OrderService', 'SettlementService', 'OrderStore', 'OrderPresenter', 'CatalogDetailPresenter', 'PaymentService', 'LedgerService', 'OrderRepository', 'PdoOrderRepository', 'LegacyPaymentCallbackService', 'IdempotencyStore', 'ReconciliationService', 'SqlMigrationInspector', 'MigrationRunner', 'PdoAuthRepository', 'LoginThrottle', 'CreditScoring', 'PdoReviewRepository', 'PdoCreditRepository', 'PdoStoreRepository', 'PdoCommerceRepository', 'ReviewPolicy', 'CreditHistory', 'PdoMerchantKycRepository', 'ImageStorage', 'LocalImageStorage', 'ImageUploadService', 'PdoMaterialImageRepository', 'MerchantContext', 'FieldMapping', 'PdoSandboxPaymentRepository', 'CommissionCalculator', 'PdoCommissionRuleRepository', 'MaterialCategory', 'PdoCategoryCatalogRepository', 'LegacyPartClassifier', 'PdoLegacyPartRepository', 'ApiAuth', 'ApiRateLimiter', 'ApiTokenRepository', 'ApiAuthException', 'PdoSupplyChainRepository', 'SupplyChainService', 'PdoBuyerCrmRepository', 'BuyerCrmService', 'PdoSupplierRepository', 'SupplierService', 'PdoMaterialMasterRepository', 'MaterialMasterService', 'ReadWriteRouter', 'ShardRouter', 'CircuitBreaker', 'DataConsistencyChecker', 'ArchivePlanner', 'VersionedCache', 'DataTierPlanner', 'PaymentReconciliation', 'ShipmentTracker', 'ProjectTaskBoard', 'RndDeliveryEngine', 'RndDemoData', 'RndPageData', 'PdoRndRepository', 'RndIndustryTemplates', 'RndProgramEngine', 'RndProgramPageData', 'RndIntegrationService', 'PdoRndProgramRepository', 'LaptopNpiTemplates', 'LaptopNpiEngine', 'LaptopNpiPageData', 'PdoLaptopNpiRepository', 'PricingEngine', 'WarehouseAllocator', 'CreditTermsEngine', 'AfterSalesService', 'GeneralLedger', 'EnterpriseSearchIndexer', 'InventoryValuation', 'InvoiceTaxEngine', 'AnalyticsSnapshot', 'SubscriptionEngine', 'RfqEngine', 'SupplierQualification', 'PartyTiering', 'PdoEnterpriseMaterialRepository', 'PdoMessagingRepository', 'ApiGateway', 'MetricsRegistry', 'DegradationManager', 'AuditTrail', 'AccessControl', 'TenantGuard', 'SecretBox', 'PdoSupplyFollowupRepository', 'BackpressureQueue', 'InventoryForecastEngine', 'PdoInventoryForecastRepository', 'CostModel', 'PdoServiceTicketRepository', 'PdoPresenceRepository', 'PdoCommentRepository', 'LocalFileStorage', 'PdoFileRepository', 'TaskPlanner', 'PdoTaskRepository', 'RevenueEngine', 'AdAuctionEngine', 'DataSubscriptionEngine', 'ChannelRevenueEngine', 'PricingExperimentEngine', 'DataWarehouseEngine', 'SearchRankingEngine', 'RecommendationEngine', 'OpsAssistantEngine', 'SupportAssistantEngine', 'SmartSelectionEngine', 'SupplierRiskEngine', 'PaymentGatewayRouter', 'RefundEngine', 'PaymentSecurityEngine', 'LogisticsRatingEngine', 'CarrierGateway', 'ReverseLogisticsEngine', 'MultiWarehouseAllocator', 'FinancialStatementsEngine', 'ProjectPortfolioEngine', 'KeyRotationEngine', 'UploadSecurityEngine', 'AuditChainEngine', 'TenantIsolationEngine', 'PermissionMatrixEngine', 'RealtimeGateway', 'PresenceCache', 'PasswordRotationEngine', 'AlertEngine', 'DatabaseCapabilityEngine', 'EntityInteractionService', 'EmojiCatalog', 'PdoShardRegistryRepository', 'SearchQueryParser', 'PdoSearchRepository', 'SearchOptimization2000', 'ScaleApiFacade', 'SearchSuggestionPageData', 'PdoEnterpriseDirectoryRepository', 'EnterpriseDirectoryService', 'EnterpriseDirectoryApi', 'EnterpriseDirectoryPageData', 'PdoStoreProductDirectoryRepository', 'StoreProductDirectoryService', 'StoreProductDirectoryApi', 'StoreProductDirectoryPageData', 'FilePolicy', 'FilePreview', 'MaterialDatasheet', 'MaterialDatasheetRepository'];
foreach ($classes as $class) {
    $exists = in_array($class, ['MaterialRepository', 'Storage', 'ImageStorage', 'OrderRepository'], true) ? interface_exists($class) : class_exists($class);
    $exists ? ok('class ' . $class) : bad('class ' . $class);
}
foreach ([
    'PdoSearchEventRepository',
    'SearchAnalyticsService',
    'SearchAnalyticsApi',
    'SearchAnalyticsPageData',
    'PdoSearchFallbackRepository',
    'SearchFallbackService',
    'SearchFallbackApi',
    'SearchDegradationPageData',
    'FileSearchCache',
    'SearchCachePageData',
] as $class) {
    class_exists($class) ? ok('class ' . $class) : bad('class ' . $class);
}
foreach ([
    'PdoReleasePipelineRepository',
    'ReleasePipelineService',
    'ReleasePipelineApi',
    'ReleasePipelinePageData',
] as $class) {
    class_exists($class) ? ok('class ' . $class) : bad('class ' . $class);
}
foreach ([
    'PdoRollbackDrillRepository',
    'RollbackDrillService',
    'RollbackDrillApi',
    'RollbackDrillPageData',
] as $class) {
    class_exists($class) ? ok('class ' . $class) : bad('class ' . $class);
}
foreach ([
    'ProcurementException',
    'PdoPurchaseRequirementRepository',
    'PurchaseRequirementService',
    'PurchaseRequirementApi',
    'PurchaseRequirementPageData',
    'PdoRfqQuoteRepository',
    'RfqQuoteService',
    'RfqQuoteApi',
    'RfqQuotePageData',
    'PdoPriceComparisonRepository',
    'PriceComparisonService',
    'DegradationRefreshPolicy',
    'PdoContractRepository',
    'ContractService',
    'ContractApi',
    'ContractPageData',
    'PdoOrderLifecycleRepository',
    'TradeOrderLifecycleService',
    'OrderLifecycleApi',
    'BuyerComparisonPageData',
    'PdoPaymentIntentRepository',
    'PaymentIntentService',
    'PaymentApi',
    'PaymentPageData',
    'PdoSettlementPlanRepository',
    'SettlementPlanService',
    'SettlementPlanApi',
    'BuyerOrderPageData',
    'PdoAfterSalesCaseRepository',
    'AfterSalesCaseService',
    'AfterSalesCaseApi',
    'AfterSalesPageData',
    'PdoCreditAccountRepository',
    'CreditAccountService',
    'CreditAccountApi',
    'SettlementPageData',
    'CreditAccountPageData',
    'PdoTradeRiskRepository',
    'TradeRiskService',
    'TradeRiskApi',
    'TradeRiskPageData',
    'PdoMultiWarehouseRepository',
    'MultiWarehouseInventoryService',
    'MultiWarehouseApi',
] as $class) {
    class_exists($class) ? ok('class ' . $class) : bad('class ' . $class);
}

$button = CuiButton::render(['label' => '测试', 'variant' => 'primary', 'icon' => 'upload']);
str_contains($button, '<button') && str_contains($button, 'btn-primary') && str_contains($button, '<svg') ? ok('CuiButton 输出') : bad('CuiButton 输出', $button);
$table = CuiTable::render(['物料', '金额'], [['TE', '¥18.50']]);
str_contains($table, 'data-label="物料"') && str_contains($table, '<table') ? ok('CuiTable 输出') : bad('CuiTable 输出');
$field = CuiField::render(['label' => '型号', 'name' => 'mpn', 'required' => true]);
str_contains($field, 'name="mpn"') && str_contains($field, 'required') ? ok('CuiField 输出') : bad('CuiField 输出');
$escaped = CuiHtml::e('<script>alert(1)</script>');
!str_contains($escaped, '<script>') ? ok('转义 XSS') : bad('转义 XSS', $escaped);

// 5. 路由渲染（CLI 捕获 HTML）
echo '[5/7] 路由渲染' . PHP_EOL;
$routes = [
    '/', '/search', '/search/suggest', '/enterprises', '/category/resistor', '/p/p1', '/p/p1/datasheet', '/bom', '/bom/B-1',
    '/files',
    '/orders/SO-20261124-0081', '/seller', '/seller/listings/new',
    '/qc/QC-20261124-018', '/quality/analytics', '/ops/pick/P-1024', '/pda', '/admin/orders',
    '/seller/settlements', '/ui', '/trace', '/login', '/shops', '/shop/hqb-industrial', '/admin/credits',
    '/scale',
    '/workbench',
    '/admin/kyc-review',
    '/admin/dedup',
    '/quotes/compare',
    '/ops/capacity',
    '/seller/orders',
    '/admin/search-analytics',
    '/admin/search-degradation',
    '/admin/search-cache',
    '/admin/release-pipeline',
    '/admin/rollback-drill',
    '/buyer/requirements',
    '/buyer/rfqs',
    '/buyer/comparisons',
    '/buyer/contracts',
    '/buyer/orders',
    '/buyer/payments',
    '/buyer/after-sales',
    '/finance/settlements',
    '/finance/reconciliation',
    '/finance/invoices',
    '/finance/credit',
    '/admin/risk-control',
    '/rnd',
    '/rnd/projects',
    '/rnd/projects/1',
    '/rnd/requirements',
    '/rnd/defects',
    '/rnd/iterations',
    '/rnd/releases',
    '/rnd/metrics',
    '/rnd/programs',
    '/rnd/programs/1',
    '/rnd/disciplines',
    '/rnd/integration',
    '/rnd/final-items',
    '/laptop-npi',
    '/laptop-npi/programs',
    '/laptop-npi/programs/1',
    '/laptop-npi/templates',
    '/laptop-npi/readiness',
    '/laptop-npi/knowledge',
    '/laptop-npi/integration',
];
Auth::logout();
Auth::attempt('admin@demo', 'demo123') ? ok('admin 登录（路由烟测）') : bad('admin 登录（路由烟测）');
foreach ($routes as $path) {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    http_response_code(200);
    ob_start();
    try {
        CuiRouter::dispatch();
        $html = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        bad('route ' . $path, $e->getMessage());
        continue;
    }
    $good = str_contains($html, '<html') && str_contains($html, '</html>') && !str_contains($html, 'Fatal error');
    $good ? ok('route ' . $path, strlen($html) . ' bytes') : bad('route ' . $path, '输出不完整');
}

// 404
$_SERVER['REQUEST_URI'] = '/__not_found__';
$_GET = [];
http_response_code(200);
ob_start();
CuiRouter::dispatch();
$html404 = (string) ob_get_clean();
str_contains($html404, '页面不存在') || str_contains($html404, '404') ? ok('route 404') : bad('route 404');

// 5b. 慢查询规则巡检（静态样例，不连库）
echo '[5b] 慢查询规则巡检' . PHP_EOL;
$qaudit = QueryPlanRules::audit([
    ['table' => 'material', 'type' => 'ref', 'key' => 'idx_status', 'rows' => 10, 'extra' => ''],
    ['table' => 'listing', 'type' => 'ALL', 'key' => null, 'rows' => 100, 'extra' => 'Using where'],
], 5);
$qaudit['checked'] === 2 && $qaudit['ok'] === 1 && $qaudit['warn'] === 1
    ? ok('慢查询规则分类', 'ok=1 warn=1')
    : bad('慢查询规则分类', json_encode($qaudit));
QueryPlanRules::thresholds()['rows_critical'] === 1_000_000
    ? ok('慢查询阈值')
    : bad('慢查询阈值');

// API 只读路由（CLI 捕获 JSON）
echo '[5b/7] API' . PHP_EOL;
$apiRoutes = ['/api/v1/health', '/api/v1/materials', '/api/v1/materials/p1', '/api/v1/orders/SO-20261124-0081', '/api/v1/state', '/api/v1/search/suggest', '/api/v1/directory/enterprises', '/api/v1/directory/shops', '/api/v1/search/analytics/events', '/api/v1/search/analytics/summary', '/api/v1/search/degradation/status', '/api/v1/search/fallback', '/api/v1/ops/release-pipeline/status', '/api/v1/ops/release-pipeline/summary', '/api/v1/ops/release-pipeline/stages', '/api/v1/ops/release-pipeline/gates', '/api/v1/ops/release-pipeline/runs', '/api/v1/ops/rollback-drills', '/api/v1/ops/rollback-drills/summary', '/api/v1/procurement/requirements', '/api/v1/procurement/requirements/summary', '/api/v1/procurement/rfqs', '/api/v1/procurement/rfqs/summary', '/api/v1/procurement/comparisons', '/api/v1/procurement/comparisons/summary', '/api/v1/contracts', '/api/v1/contracts/summary', '/api/v1/trade/orders', '/api/v1/trade/orders/summary', '/api/v1/payments/intents', '/api/v1/payments/intents/summary', '/api/v1/settlements/plans', '/api/v1/settlements/plans/summary', '/api/v1/settlements/plans/reconciliation', '/api/v1/after-sales/cases', '/api/v1/after-sales/cases/summary', '/api/v1/credit/accounts', '/api/v1/credit/accounts/summary', '/api/v1/credit/aging', '/api/v1/risk/events', '/api/v1/risk/events/summary', '/api/v1/risk/rules', '/api/v1/inventory/warehouses', '/api/v1/inventory/balances', '/api/v1/inventory/summary'];
foreach ($apiRoutes as $path) {
    ob_start();
    Api::dispatch('GET', $path);
    $raw = (string) ob_get_clean();
    $json = json_decode($raw, true);
    $good = is_array($json) && ($json['error'] ?? null) === null && isset($json['meta']['request_id']);
    $good ? ok('api ' . $path, strlen($raw) . ' bytes') : bad('api ' . $path, $raw);
}
// 搜索 API（演示模式或真实库均可）
$_GET = ['q' => '连接器', 'limit' => '5'];
ob_start();
Api::dispatch('GET', '/api/v1/search');
$searchRaw = (string) ob_get_clean();
$_GET = [];
$searchJson = json_decode($searchRaw, true);
is_array($searchJson) && ($searchJson['error'] ?? null) === null && isset($searchJson['data']['items'])
    ? ok('api /api/v1/search', strlen($searchRaw) . ' bytes')
    : bad('api /api/v1/search', $searchRaw);
Api::withBody([
    'lines' => [['qty' => 10, 'unit' => 18.50]],
    'options' => ['qc_fee' => 20, 'fulfillment_fee' => 10, 'shipping' => 5, 'service_rate' => 0.03, 'tax_rate' => 0.13],
]);ob_start();
Api::dispatch('POST', '/api/v1/quotes');
$quoteRaw = (string) ob_get_clean();
$quoteJson = json_decode($quoteRaw, true);
Api::withBody(null);
(abs((float) ($quoteJson['data']['subtotal'] ?? 0) - 225.55) < 0.001) ? ok('api POST /quotes') : bad('api POST /quotes', $quoteRaw);
Api::withBody(['csv' => "mpn,qty\nTE,200\n"]);
ob_start();
Api::dispatch('POST', '/api/v1/bom/parse');
$parseRaw = (string) ob_get_clean();
$parseJson = json_decode($parseRaw, true);
Api::withBody(null);
(($parseJson['data']['count'] ?? 0) === 1) ? ok('api POST /bom/parse') : bad('api POST /bom/parse', $parseRaw);

// 6. manifest
echo '[6/7] manifest' . PHP_EOL;
$manifestFile = PLATFORM_PATH . '/manifest.json';
if (!is_file($manifestFile)) {
    warn('manifest.json 不存在', '先运行 php bin/snapshot.php（只更新 manifest）');
} else {
    $manifest = json_decode((string) file_get_contents($manifestFile), true);
    if (!is_array($manifest) || !is_array($manifest['files'] ?? null)) {
        bad('manifest 结构');
    } else {
        $badHash = 0;
        $missing = 0;
        foreach ($manifest['files'] as $rel => $meta) {
            $file = PLATFORM_PATH . '/' . $rel;
            if (!is_file($file)) {
                $missing++;
                continue;
            }
            if (!hash_equals((string) ($meta['sha256'] ?? ''), hash_file('sha256', $file))) {
                $badHash++;
            }
        }
        $missing === 0 ? ok('manifest 文件存在', (string) count($manifest['files'])) : bad('manifest 缺失文件', (string) $missing);
        $badHash === 0 ? ok('manifest SHA-256') : bad('manifest SHA-256', (string) $badHash);
    }
}

// 7. 旧代码存在性
echo '[7/7] 旧代码保护' . PHP_EOL;
$legacy = [
    'class/mysql.php', 'class/page.php', 'class/login.php', 'class/database.php',
    'material.php', 'header.php', 'login.php', 'register.php', '.git',
];
foreach ($legacy as $rel) {
    $path = MATERIAL_PATH . '/' . $rel;
    file_exists($path) ? ok('legacy ' . $rel) : bad('legacy ' . $rel . ' 丢失');
}

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . ' / WARN ' . $warn . PHP_EOL;
if ($fail > 0) {
    echo '失败项：' . PHP_EOL;
    foreach ($failures as $f) {
        echo ' - ' . $f . PHP_EOL;
    }
    $out = (string) ob_get_clean();
    echo $out;
    exit(1);
}
$out = (string) ob_get_clean();
echo $out;
exit(0);
