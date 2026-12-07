<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\OwnerDashboardController;
use App\Http\Controllers\OnecSalesController;
use App\Http\Controllers\LabelPrintController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SneakerDailySalesController;
use App\Http\Controllers\SneakerSaleController;
use App\Http\Controllers\UnlinkedSalesController;
use App\Http\Controllers\WarehouseAnalyticsController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\SneakerReportController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\CallRecordingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Settings\IntegrationController;
use App\Http\Controllers\Settings\UserController as SettingsUserController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Webhooks\MegafonVatsWebhookController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Http\Controllers\Webhooks\VkWebhookController;
use App\Http\Controllers\Webhooks\AvitoWebhookController;
use App\Http\Controllers\Webhooks\TildaWebhookController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MeasurementController;
use App\Http\Controllers\NonClosureController;
use App\Http\Controllers\CeilingProjectController;
use App\Http\Controllers\Settings\BitrixImportController;

// Webhooks (public)
Route::post('/webhooks/megafon/vats', [MegafonVatsWebhookController::class, 'handle'])
    ->name('webhooks.megafon.vats');

Route::post('/webhooks/telegram', [TelegramWebhookController::class, 'handle'])
    ->name('webhooks.telegram');

Route::post('/webhooks/vk', [VkWebhookController::class, 'handle'])
    ->name('webhooks.vk');

// Avito: POST (events) + GET (OAuth redirect)
Route::match(['GET','POST'], '/webhooks/avito', [AvitoWebhookController::class, 'handle'])
    ->name('webhooks.avito');

Route::post('/webhooks/tilda', [TildaWebhookController::class, 'handle'])
    ->name('webhooks.tilda');

Route::get('/', function () {
    $user = request()->user();

    if (!$user) {
        return redirect()->route('login');
    }

    return redirect()->route(match ($user->role) {
        'measurer' => 'calendar.index',
        'constructor' => 'ceiling-projects.index',
        'documents_operator' => 'nonclosures.index',
        'sneaker_owner' => 'owner.dashboard',
        'sneaker_head', 'sneaker_operator' => 'sale.quick',
        default => 'deals.kanban',
    });
})->middleware('auth');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.perform');
Route::match(['GET', 'POST'], '/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::middleware('desk')->group(function () {
        Route::get('/deals/kanban', [DealController::class, 'kanban'])->name('deals.kanban');
        Route::get('/deals', [DealController::class, 'index'])->name('deals.index');
        Route::get('/deals/closed', [DealController::class, 'closed'])->name('deals.closed');
        Route::get('/deals/create', [DealController::class, 'create'])->name('deals.create');
        Route::post('/deals', [DealController::class, 'store'])->name('deals.store');
        Route::get('/deals/{deal}', [DealController::class, 'show'])->name('deals.show');
        Route::patch('/deals/{deal}', [DealController::class, 'update'])->name('deals.update');
        Route::post('/deals/{deal}/stage', [DealController::class, 'changeStage'])->name('deals.stage');
        Route::post('/deals/{deal}/close', [DealController::class, 'close'])->name('deals.close');
        Route::post('/deals/{deal}/sale-item', [DealController::class, 'setSaleItem'])->name('deals.sale-item');
        Route::post('/deals/{deal}/return', [DealController::class, 'returnSale'])->name('deals.return');
        Route::post('/deals/{deal}/marks', [DealController::class, 'addDealMarks'])->name('deals.marks.add');
        Route::get('/deals/{deal}/receipt', [DealController::class, 'receipt'])->name('deals.receipt');
        Route::post('/deals/{deal}/voice-note', [DealController::class, 'storeVoiceNote'])->name('deals.voice-note.store');
        Route::post('/deals/broadcast-today', [DealController::class, 'broadcastToday'])->name('deals.broadcast-today');
        Route::middleware('admin.only')->group(function () {
            Route::get('/deals/{deal}/ceiling-project', [CeilingProjectController::class, 'showForDeal'])->name('deals.ceiling-project.show');
        });

        // Kanban drag&drop move
        Route::post('/deals/{deal}/move', [DealController::class, 'move'])->name('deals.move');
        Route::post('/deals/bulk-move', [DealController::class, 'bulkMove'])->name('deals.bulk-move');

        Route::post('/tasks', [TaskController::class, 'storeFromPage'])->name('tasks.page.store');
        Route::post('/deals/{deal}/tasks', [TaskController::class, 'store'])->name('tasks.store');

        // Call recordings
        Route::post('/recordings/{recording}/transcribe', [CallRecordingController::class, 'transcribe'])->name('recordings.transcribe');

        // Media proxy (Telegram files without exposing bot token)
        Route::get('/media/telegram/{conversation}/{fileId}', [MediaController::class, 'telegram'])
            ->name('media.telegram');

        // Chats (Messenger)
        Route::get('/chats', [ChatController::class, 'index'])->name('chats.index');
        Route::post('/chats/read-all', [ChatController::class, 'markAllRead'])->name('chats.read-all');
        Route::get('/chats/list', [ChatController::class, 'list'])->name('chats.list');
        Route::get('/chats/{conversation}', [ChatController::class, 'show'])->name('chats.show');
        Route::get('/chats/{conversation}/poll', [ChatController::class, 'poll'])->name('chats.poll');
        Route::post('/chats/{conversation}/messages', [ChatController::class, 'send'])->name('chats.send');
        Route::post('/chats/{conversation}/read', [ChatController::class, 'markRead'])->name('chats.read');
    });

    Route::middleware('tasks')->group(function () {
        Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
        Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
        Route::post('/tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
    });

    // Кроссовки: канбан закупок (отдельное пространство, роли sneaker_*)
    Route::middleware('purchases')->group(function () {
        Route::get('/purchases/kanban', [PurchaseController::class, 'kanban'])->name('purchases.kanban');
        Route::get('/purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
        Route::get('/purchases/import', [PurchaseController::class, 'importForm'])->name('purchases.import.form');
        Route::post('/purchases/import', [PurchaseController::class, 'importRun'])->name('purchases.import.run');
        Route::get('/purchases/in-transit', [PurchaseController::class, 'inTransit'])->name('purchases.inTransit');
        Route::post('/purchases/receive-batch', [PurchaseController::class, 'receiveBatch'])->name('purchases.receiveBatch');
        Route::post('/purchases/mark-white', [PurchaseController::class, 'markWhite'])->name('purchases.markWhite');
        Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
        Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
        Route::patch('/purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
        Route::post('/purchases/{purchase}/move', [PurchaseController::class, 'move'])->name('purchases.move');
        Route::post('/purchases/{purchase}/close', [PurchaseController::class, 'close'])->name('purchases.close');

        // Склад кроссовок (остатки по позициям)
        Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
        Route::get('/warehouse/export', [WarehouseController::class, 'export'])->name('warehouse.export');
        Route::post('/warehouse', [WarehouseController::class, 'store'])->name('warehouse.store');
        Route::patch('/warehouse/{item}', [WarehouseController::class, 'update'])->name('warehouse.update');
        Route::post('/warehouse/{item}/replenish', [WarehouseController::class, 'replenish'])->name('warehouse.replenish');
        Route::delete('/warehouse/{item}', [WarehouseController::class, 'destroy'])->name('warehouse.destroy');
        Route::patch('/warehouse/products/{product}', [WarehouseController::class, 'updateProduct'])->name('warehouse.product.update');
        Route::patch('/warehouse/products/{product}/prices', [WarehouseController::class, 'updateProductPrices'])->name('warehouse.product.prices');
        Route::post('/warehouse/products/{product}/photo', [WarehouseController::class, 'uploadProductPhoto'])->name('warehouse.product.photo.upload');
        Route::delete('/warehouse/products/{product}/photo', [WarehouseController::class, 'deleteProductPhoto'])->name('warehouse.product.photo.delete');
        Route::get('/warehouse/products/{product}/label', [WarehouseController::class, 'label'])->name('warehouse.product.label');
        Route::get('/warehouse/import', [WarehouseController::class, 'importForm'])->name('warehouse.import.form');
        Route::post('/warehouse/import', [WarehouseController::class, 'importRun'])->name('warehouse.import.run');
        // Приёмка со сканером (ТСД)
        Route::get('/warehouse/receiving', [WarehouseController::class, 'receivingForm'])->name('warehouse.receiving');
        Route::get('/warehouse/analytics', [WarehouseAnalyticsController::class, 'index'])->name('warehouse.analytics');
        Route::get('/warehouse/analytics/export', [WarehouseAnalyticsController::class, 'export'])->name('warehouse.analytics.export');
        Route::get('/warehouse/reorder', [WarehouseController::class, 'reorderSuggestions'])->name('warehouse.reorder');
        Route::post('/warehouse/bulk', [WarehouseController::class, 'bulkAction'])->name('warehouse.bulk');
        Route::get('/help', [HelpController::class, 'index'])->name('help.index');
        Route::get('/help/simple', [HelpController::class, 'simple'])->name('help.simple');
        Route::get('/help/download', [HelpController::class, 'download'])->name('help.download');
        // Быстрая продажа (один экран для продавца)
        Route::get('/sale', [SneakerSaleController::class, 'form'])->name('sale.quick');
        Route::post('/sale', [SneakerSaleController::class, 'store'])->name('sale.quick.store');
        // подарочные сертификаты (10.11.2026)
        Route::get('/certificates', [\App\Http\Controllers\GiftCertificateController::class, 'index'])->name('certificates.index');
        Route::post('/certificates/sell', [\App\Http\Controllers\GiftCertificateController::class, 'sell'])->name('certificates.sell');
        Route::post('/certificates/cashout', [\App\Http\Controllers\GiftCertificateController::class, 'cashout'])->name('certificates.cashout');
        Route::post('/certificates/stock', [\App\Http\Controllers\GiftCertificateController::class, 'stock'])->name('certificates.stock');
        Route::post('/certificates/{sale}/cancel', [\App\Http\Controllers\GiftCertificateController::class, 'cancel'])->name('certificates.cancel');
        // «Расходы» (24.11.2026): траты магазина — вносят все роли кроссовок, руководство видит все
        Route::withoutMiddleware('purchases')->middleware(\App\Http\Middleware\RequireSneakerAccess::class)->group(function () {
            Route::get('/expenses', [\App\Http\Controllers\ShopExpenseController::class, 'index'])->name('expenses.index');
            Route::post('/expenses', [\App\Http\Controllers\ShopExpenseController::class, 'store'])->name('expenses.store');
            Route::delete('/expenses/{expense}', [\App\Http\Controllers\ShopExpenseController::class, 'destroy'])->name('expenses.destroy');
            Route::post('/expenses/{expense}/reimburse', [\App\Http\Controllers\ShopExpenseController::class, 'reimburse'])->name('expenses.reimburse');
            Route::get('/expenses/{expense}/receipt', [\App\Http\Controllers\ShopExpenseController::class, 'receipt'])->name('expenses.receipt');
            // «Касса» (07.12.2026): деньги с последней передачи и за какие продажи; «Передал деньги» — касса обнуляется
            Route::get('/cash', [\App\Http\Controllers\CashBoxController::class, 'index'])->name('cash.index');
            Route::post('/cash/handover', [\App\Http\Controllers\CashBoxController::class, 'handover'])->name('cash.handover');
            Route::delete('/cash/handover/{handover}', [\App\Http\Controllers\CashBoxController::class, 'destroy'])->name('cash.handover.destroy');
            // «Списать без продажи» (07.12.2026): возврат поставщику, взял Рустам, подарок — в продажи и кассу не идёт
            Route::get('/writeoffs', [\App\Http\Controllers\StockWriteoffController::class, 'index'])->name('writeoffs.index');
            Route::post('/writeoffs', [\App\Http\Controllers\StockWriteoffController::class, 'store'])->name('writeoffs.store');
            Route::delete('/writeoffs/{writeoff}', [\App\Http\Controllers\StockWriteoffController::class, 'destroy'])->name('writeoffs.destroy');
        });
        // «Продажи за день» — и владельцу (он видит только отчёты), поэтому не 'purchases', а все роли кроссовок
        Route::get('/sale/day', [SneakerDailySalesController::class, 'index'])
            ->withoutMiddleware('purchases')->middleware(\App\Http\Middleware\RequireSneakerAccess::class)
            ->name('sale.day');
        // Печать на термопринтер: ценники, этикетки, «Честный знак»
        Route::match(['get', 'post'], '/print/labels', [LabelPrintController::class, 'index'])->name('print.labels');
        Route::get('/print/driver', [LabelPrintController::class, 'driver'])->name('print.driver');
        // Скан сканером штрихкодов → карточка товара (продажа / информация)
        Route::get('/scan', [ScanController::class, 'show'])->name('scan');
        Route::post('/warehouse/receiving', [WarehouseController::class, 'receivingScan'])->name('warehouse.receiving.scan');
        // Коды маркировки (Честный знак)
        Route::post('/warehouse/items/{item}/marks', [WarehouseController::class, 'addItemMarks'])->name('warehouse.item.marks.add');
        Route::delete('/warehouse/marks/{mark}', [WarehouseController::class, 'deleteMark'])->name('warehouse.mark.delete');
        // Реализация (посредники)
        Route::get('/warehouse/consignments', [WarehouseController::class, 'consignmentsIndex'])->name('warehouse.consignments');
        Route::post('/warehouse/items/{item}/consign', [WarehouseController::class, 'giveConsignment'])->name('warehouse.item.consign');
        Route::post('/warehouse/consignments/{consignment}/resolve', [WarehouseController::class, 'resolveConsignment'])->name('warehouse.consignment.resolve');
        // Сверка: продажи, отмеченные «списано», но без пары со склада (загрузка истории 07.07) + отрицательные остатки
        Route::get('/warehouse/unlinked-sales', [UnlinkedSalesController::class, 'index'])->name('warehouse.unlinked');
        Route::post('/warehouse/unlinked-sales/{deal}/link', [UnlinkedSalesController::class, 'link'])->name('warehouse.unlinked.link');
        Route::post('/warehouse/unlinked-sales/{deal}/skip', [UnlinkedSalesController::class, 'skip'])->name('warehouse.unlinked.skip');
        Route::post('/warehouse/unlinked-sales/{deal}/undo', [UnlinkedSalesController::class, 'undo'])->name('warehouse.unlinked.undo');
        Route::post('/warehouse/items/{item}/zero', [UnlinkedSalesController::class, 'zero'])->name('warehouse.item.zero');
        // 1С «Обувь»: продажи белых пар (отчёт о розничных продажах по дням; выгружает станция)
        Route::get('/onec', [OnecSalesController::class, 'index'])->name('onec.index');
        Route::post('/deals/{deal}/sale-flags', [OnecSalesController::class, 'setFlags'])->name('deals.sale-flags');

        // Отчёт по кроссовкам (продажи/прибыль/склад)
        // Сводная панель владельца (роль sneaker_owner; head — для контроля)
        Route::get('/owner', [OwnerDashboardController::class, 'index'])
            ->withoutMiddleware('purchases')->middleware('owner')
            ->name('owner.dashboard');
        // «Вложения и поставщики» на сводке кроссовок (30.11.2026): цифры вносят владелец и руководитель
        Route::post('/owner/balance', [OwnerDashboardController::class, 'saveBalance'])
            ->withoutMiddleware('purchases')->middleware('owner')
            ->name('owner.balance');
        // Та же сводка — вкладка «Потолки»: только владелец всех бизнесов (users.all_businesses)
        Route::get('/owner/ceilings', [\App\Http\Controllers\OwnerCeilingsController::class, 'index'])
            ->withoutMiddleware('purchases')->middleware('owner')
            ->name('owner.ceilings');
        // ставки руководства для строк договоров без цены в 1С (страница — owner.ceilings?rates=1)
        Route::post('/owner/ceilings/rates', [\App\Http\Controllers\OwnerCeilingsController::class, 'saveRates'])
            ->withoutMiddleware('purchases')->middleware('owner')
            ->name('owner.ceilings.rates');
        // «SMM-контент»: реклама клипов VK по бизнесу (потолки — владельцу всех бизнесов, кроссовки — как сводка)
        Route::get('/owner/smm/{business}', [\App\Http\Controllers\OwnerSmmController::class, 'show'])
            ->withoutMiddleware('purchases')->middleware('owner')
            ->whereIn('business', ['ceilings', 'sneakers'])
            ->name('owner.smm');
        Route::get('/sneaker/report', [SneakerReportController::class, 'index'])->name('sneaker.report');
        Route::get('/sneaker/report/export', [SneakerReportController::class, 'export'])->name('sneaker.report.export');
    });

    // Projecting (admin + constructor)
    Route::middleware('projecting')->group(function () {
        Route::get('/ceiling-projects', [CeilingProjectController::class, 'index'])->name('ceiling-projects.index');
        Route::post('/ceiling-projects', [CeilingProjectController::class, 'store'])->name('ceiling-projects.store');
        Route::get('/ceiling-projects/{project}', [CeilingProjectController::class, 'show'])->name('ceiling-projects.show');
        Route::get('/ceiling-projects/{project}/drafting', [CeilingProjectController::class, 'drafting'])->name('ceiling-projects.drafting');
        Route::post('/ceiling-projects/{project}/duplicate', [CeilingProjectController::class, 'duplicate'])->name('ceiling-projects.duplicate');
        Route::patch('/ceiling-projects/{project}/archive', [CeilingProjectController::class, 'archive'])->name('ceiling-projects.archive');
        Route::patch('/ceiling-projects/{project}/restore', [CeilingProjectController::class, 'restore'])->name('ceiling-projects.restore');
        Route::patch('/ceiling-projects/{project}', [CeilingProjectController::class, 'update'])->name('ceiling-projects.update');
        Route::delete('/ceiling-projects/{project}', [CeilingProjectController::class, 'destroy'])->name('ceiling-projects.destroy');
        Route::post('/ceiling-projects/{project}/apply-estimate', [CeilingProjectController::class, 'applyEstimate'])->name('ceiling-projects.apply-estimate');
        Route::post('/ceiling-projects/{project}/sketch-image', [CeilingProjectController::class, 'uploadSketchSheet'])->name('ceiling-projects.sketch-image.upload');
        Route::get('/ceiling-projects/{project}/sketch-image', [CeilingProjectController::class, 'sketchImage'])->name('ceiling-projects.sketch-image.show');
        Route::post('/ceiling-projects/{project}/sketch-crop', [CeilingProjectController::class, 'saveSketchCrop'])->name('ceiling-projects.sketch-crop.update');
        Route::post('/ceiling-projects/{project}/reference-image', [CeilingProjectController::class, 'uploadReferenceImage'])->name('ceiling-projects.reference-image.upload');
        Route::get('/ceiling-projects/{project}/reference-image', [CeilingProjectController::class, 'referenceImage'])->name('ceiling-projects.reference-image.show');
        Route::post('/ceiling-projects/{project}/sketch-recognition', [CeilingProjectController::class, 'recognizeSketchCrop'])->name('ceiling-projects.sketch-recognition');
        Route::post('/ceiling-projects/{project}/sketch-recognition/apply', [CeilingProjectController::class, 'applySketchRecognition'])->name('ceiling-projects.sketch-recognition.apply');
        Route::post('/ceiling-projects/{project}/rooms', [CeilingProjectController::class, 'storeRoom'])->name('ceiling-projects.rooms.store');
        Route::patch('/ceiling-projects/{project}/rooms/{room}', [CeilingProjectController::class, 'updateRoom'])->name('ceiling-projects.rooms.update');
        Route::patch('/ceiling-projects/{project}/rooms/{room}/geometry', [CeilingProjectController::class, 'updateRoomGeometry'])->name('ceiling-projects.rooms.geometry.update');
        Route::get('/ceiling-projects/{project}/rooms/{room}/panels', [CeilingProjectController::class, 'roomPanels'])->name('ceiling-projects.rooms.panels.show');
        Route::get('/ceiling-projects/{project}/production', [CeilingProjectController::class, 'productionPacket'])->name('ceiling-projects.production.show');
        Route::post('/ceiling-projects/{project}/rooms/{room}/elements', [CeilingProjectController::class, 'storeRoomElement'])->name('ceiling-projects.rooms.elements.store');
        Route::patch('/ceiling-projects/{project}/rooms/{room}/elements/{element}', [CeilingProjectController::class, 'updateRoomElement'])->name('ceiling-projects.rooms.elements.update');
        Route::delete('/ceiling-projects/{project}/rooms/{room}/elements/{element}', [CeilingProjectController::class, 'destroyRoomElement'])->name('ceiling-projects.rooms.elements.destroy');
        Route::delete('/ceiling-projects/{project}/rooms/{room}', [CeilingProjectController::class, 'destroyRoom'])->name('ceiling-projects.rooms.destroy');
    });

    // Settings: integrations (admin only)
    Route::middleware('admin.only')->group(function () {
        Route::get('/settings/integrations', [IntegrationController::class, 'index'])->name('settings.integrations.index');
        Route::get('/settings/integrations/{provider}', [IntegrationController::class, 'show'])->name('settings.integrations.show');
        Route::post('/settings/integrations/{provider}/connect', [IntegrationController::class, 'connect'])->name('settings.integrations.connect');
        Route::post('/settings/integrations/{provider}/disconnect', [IntegrationController::class, 'disconnect'])->name('settings.integrations.disconnect');
        Route::post('/settings/integrations/{provider}/test-send', [IntegrationController::class, 'testSend'])->name('settings.integrations.testSend');
        Route::get('/settings/imports/bitrix', [BitrixImportController::class, 'index'])->name('settings.imports.bitrix.index');
        Route::post('/settings/imports/bitrix', [BitrixImportController::class, 'import'])->name('settings.imports.bitrix.import');

        // Avito OAuth flow (redirect starts here, callback hits /webhooks/avito)
        Route::get('/settings/integrations/avito/oauth/start', [IntegrationController::class, 'avitoOauthStart'])
            ->name('settings.integrations.avito.oauth.start');
    });

    // Settings: users (admin only)
    Route::get('/settings/users', [SettingsUserController::class, 'index'])
        ->middleware('admin')
        ->name('settings.users.index');
    Route::post('/settings/users', [SettingsUserController::class, 'store'])
        ->middleware('admin')
        ->name('settings.users.store');
    Route::post('/settings/users/{user}/toggle', [SettingsUserController::class, 'toggleActive'])
        ->middleware('admin')
        ->name('settings.users.toggle');
    Route::post('/settings/users/{user}/password', [SettingsUserController::class, 'updatePassword'])
        ->middleware('admin')
        ->name('settings.users.password');

    // Reports (personal for users, aggregated for main_operator/admin)
    Route::get('/reports/monthly', [ReportController::class, 'monthly'])
        ->middleware('reports')
        ->name('reports.monthly');

    // Measurements calendar (admin + call-center + measurers)
    Route::middleware('calendar')->group(function () {
        Route::get('/calendar', [MeasurementController::class, 'index'])->name('calendar.index');
        Route::get('/calendar/events', [MeasurementController::class, 'events'])->name('calendar.events');
        Route::post('/calendar/measurements', [MeasurementController::class, 'store'])->name('calendar.store');
        Route::patch('/calendar/measurements/{measurement}', [MeasurementController::class, 'update'])->name('calendar.update');
        Route::post('/calendar/measurements/{measurement}/claim', [MeasurementController::class, 'claim'])->name('calendar.claim');
        Route::post('/calendar/measurements/{measurement}/release', [MeasurementController::class, 'release'])->name('calendar.release');
    });

    // Non-closures table (admin + call-center)
    Route::middleware('nonclosure')->group(function () {
        // «Договоры 1С» (26.11.2026): поиск договоров во всех базах 1С через CRM «БлагоДар», без сканов
        Route::get('/contracts', [\App\Http\Controllers\ContractSearchController::class, 'index'])->name('contracts.index');
        Route::post('/contracts/searches', [\App\Http\Controllers\ContractSearchController::class, 'start'])->middleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':20,1')->name('contracts.start');
        Route::get('/contracts/searches/{id}', [\App\Http\Controllers\ContractSearchController::class, 'status'])->middleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':120,1')->name('contracts.status');
        Route::get('/nonclosures', [NonClosureController::class, 'index'])->name('nonclosures.index');
        Route::get('/nonclosures/sheets/{sheet}', [NonClosureController::class, 'showSheet'])->name('nonclosures.sheets.show');
        Route::post('/nonclosures/sheets/{sheet}/rows', [NonClosureController::class, 'storeRow'])->name('nonclosures.sheets.rows.store');
        Route::patch('/nonclosures/sheets/{sheet}/rows/{rowIndex}', [NonClosureController::class, 'updateRowState'])->name('nonclosures.sheets.rows.update');
        Route::delete('/nonclosures/sheets/{sheet}/rows/{rowIndex}', [NonClosureController::class, 'destroyRow'])->name('nonclosures.sheets.rows.destroy');
        Route::post('/nonclosures/sheets/{sheet}/columns', [NonClosureController::class, 'storeColumn'])->name('nonclosures.sheets.columns.store');
        Route::patch('/nonclosures/sheets/{sheet}/columns/{columnIndex}', [NonClosureController::class, 'updateColumn'])->name('nonclosures.sheets.columns.update');
        Route::delete('/nonclosures/sheets/{sheet}/columns/{columnIndex}', [NonClosureController::class, 'destroyColumn'])->name('nonclosures.sheets.columns.destroy');
        Route::patch('/nonclosures/sheets/{sheet}/metrics', [NonClosureController::class, 'updateMetrics'])->name('nonclosures.sheets.metrics.update');
        Route::post('/nonclosures/sheets/{sheet}/tasks', [TaskController::class, 'storeDocumentTask'])->name('nonclosures.sheets.tasks.store');
        Route::patch('/nonclosures/workspace', [NonClosureController::class, 'updateWorkspace'])->name('nonclosures.workspace.update');
        Route::post('/nonclosures/workbooks/import', [NonClosureController::class, 'importWorkbook'])->name('nonclosures.workbooks.import');
        Route::patch('/nonclosures/workbooks/{workbook}/access', [NonClosureController::class, 'updateWorkbookAccess'])->name('nonclosures.workbooks.access.update');
        Route::patch('/nonclosures/sheets/{sheet}/access', [NonClosureController::class, 'updateSheetAccess'])->name('nonclosures.sheets.access.update');
        Route::post('/nonclosures', [NonClosureController::class, 'store'])->name('nonclosures.store');
        Route::patch('/nonclosures/{nonclosure}', [NonClosureController::class, 'update'])->name('nonclosures.update');
        Route::post('/nonclosures/import', [NonClosureController::class, 'import'])->name('nonclosures.import');
    });
});
