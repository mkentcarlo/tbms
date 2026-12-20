<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

//reset password
// Route::get('changepassword', function() {
//     $user = App\Models\User::where('name', 'admin')->first();
//     $user->password = Hash::make('admin123');
//     $user->save();
  
//     echo 'Password changed successfully.';
// });

Route::get('backup', function() {
    $filename = "tbms_".strtotime(now()).".sql";
    $command = "C:/xampp/mysql/bin/mysqldump --user=".env('DB_USERNAME')." --password=".env('DB_PASSWORD')." --host=".env('DB_HOST')." ".env('DB_DATABASE') . " > ".env('BACKUP_DIR').$filename;
    exec($command);
});

Route::get('/logout', '\App\Http\Controllers\Auth\LoginController@logout');


Route::group(['middleware' => ['get.menu']], function () {
    

    Route::group(['middleware' => ['role:user', 'auth']], function () {
        // Modern UI Test Routes
        Route::get('/modern-test', function () { return view('dashboard.modern-test'); })->name('modern.test');
        Route::get('/phase2-demo', function () { return view('dashboard.phase2-demo'); })->name('phase2.demo');
        
        Route::get('/colors', function () {     return view('dashboard.colors'); });
        Route::get('/typography', function () { return view('dashboard.typography'); });
        Route::get('/charts', function () {     return view('dashboard.charts'); });
        Route::get('/widgets', function () {    return view('dashboard.widgets'); });
        Route::get('/404', function () {        return view('dashboard.404'); });
        Route::get('/500', function () {        return view('dashboard.500'); });
        Route::prefix('base')->group(function () {  
            Route::get('/breadcrumb', function(){   return view('dashboard.base.breadcrumb'); });
            Route::get('/cards', function(){        return view('dashboard.base.cards'); });
            Route::get('/carousel', function(){     return view('dashboard.base.carousel'); });
            Route::get('/collapse', function(){     return view('dashboard.base.collapse'); });

            Route::get('/forms', function(){        return view('dashboard.base.forms'); });
            Route::get('/jumbotron', function(){    return view('dashboard.base.jumbotron'); });
            Route::get('/list-group', function(){   return view('dashboard.base.list-group'); });
            Route::get('/navs', function(){         return view('dashboard.base.navs'); });

            Route::get('/pagination', function(){   return view('dashboard.base.pagination'); });
            Route::get('/popovers', function(){     return view('dashboard.base.popovers'); });
            Route::get('/progress', function(){     return view('dashboard.base.progress'); });
            Route::get('/scrollspy', function(){    return view('dashboard.base.scrollspy'); });

            Route::get('/switches', function(){     return view('dashboard.base.switches'); });
            Route::get('/tables', function () {     return view('dashboard.base.tables'); });
            Route::get('/tabs', function () {       return view('dashboard.base.tabs'); });
            Route::get('/tooltips', function () {   return view('dashboard.base.tooltips'); });
        });
        Route::prefix('buttons')->group(function () {  
            Route::get('/buttons', function(){          return view('dashboard.buttons.buttons'); });
            Route::get('/button-group', function(){     return view('dashboard.buttons.button-group'); });
            Route::get('/dropdowns', function(){        return view('dashboard.buttons.dropdowns'); });
            Route::get('/brand-buttons', function(){    return view('dashboard.buttons.brand-buttons'); });
        });
        Route::prefix('icon')->group(function () {  // word: "icons" - not working as part of adress
            Route::get('/coreui-icons', function(){         return view('dashboard.icons.coreu
                i-icons'); });
            Route::get('/flags', function(){                return view('dashboard.icons.flags'); });
            Route::get('/brands', function(){               return view('dashboard.icons.brands'); });
        });
        Route::prefix('notifications')->group(function () {  
            Route::get('/alerts', function(){   return view('dashboard.notifications.alerts'); });
            Route::get('/badge', function(){    return view('dashboard.notifications.badge'); });
            Route::get('/modals', function(){   return view('dashboard.notifications.modals'); });
        });
        Route::resource('notes', 'NotesController');
    });
    Auth::routes();

    Route::resource('resource/{table}/resource', 'ResourceController')->names([
        'index'     => 'resource.index',
        'create'    => 'resource.create',
        'store'     => 'resource.store',
        'show'      => 'resource.show',
        'edit'      => 'resource.edit',
        'update'    => 'resource.update',
        'destroy'   => 'resource.destroy'
    ]);

    // Routes accessible by all authenticated users (user, admin, super_admin)
    Route::group(['middleware' => ['role:user|admin|super_admin']], function () {
        // Profile Routes (everyone can edit their own profile)
        Route::get('profile', 'admin\ProfileController@index')->name('profile.index');
        Route::put('profile', 'admin\ProfileController@update')->name('profile.update');
        Route::put('profile/password', 'admin\ProfileController@updatePassword')->name('profile.password');
        Route::post('profile/picture', 'admin\ProfileController@updatePicture')->name('profile.picture');
        Route::delete('profile/picture', 'admin\ProfileController@removePicture')->name('profile.picture.remove');

        // Dashboard
        Route::get('dashboard', 'admin\DashboardController@index')->name('dashboard.index');
        Route::post('/select_office', 'admin\DashboardController@selectOffice')->name('dashboard.select_office');
        Route::post('/select_date', 'admin\DashboardController@selectDate')->name('dashboard.select_date');

        // Expenses
        Route::get('expenses', 'admin\ExpenseController@index')->name('expense.index');
        Route::get('expenses/create',        'admin\ExpenseController@create')->name('expense.create');
        Route::get('expenses/print_expenses',        'admin\ExpenseController@print_expenses')->name('expense.print_expenses');
        Route::post('expenses/store',        'admin\ExpenseController@store')->name('expense.store');
        Route::get('expenses/edit/{id}',        'admin\ExpenseController@edit')->name('expense.edit');
        Route::get('expenses/delete/{id}',        'admin\ExpenseController@delete')->name('expense.delete');
        Route::post('expenses/update/{id}',        'admin\ExpenseController@update')->name('expense.update');
        Route::get('expenses/get_office_allotment_balance',        'admin\ExpenseController@get_office_allotment_balance')->name('expense.get_office_allotment_balance');
        Route::get('expenses/print/{id}',        'admin\ExpenseController@print')->name('expense.print');
        Route::get('expenses/autocomplete',        'admin\ExpenseController@autocomplete')->name('expense.autocomplete');

        // Offices
        Route::get('offices',        'admin\OfficesController@index')->name('office.index');
        Route::post('offices/store',        'admin\OfficesController@store')->name('office.store');
        Route::post('offices/store_ooe',        'admin\OfficesController@store_ooe')->name('office.store_ooe');
        Route::post('offices/update/{id}',        'admin\OfficesController@update')->name('office.update');
        Route::post('offices/update_ooe/{id}',        'admin\OfficesController@update_ooe')->name('office.update_ooe');
        Route::get('offices/create',        'admin\OfficesController@create')->name('office.create');
        Route::get('offices/create_ooe',        'admin\OfficesController@create_ooe')->name('office.create_ooe');
        Route::get('offices/edit/{id}',        'admin\OfficesController@edit')->name('office.edit');
        Route::get('offices/edit_ooe/{id}',        'admin\OfficesController@edit_ooe')->name('office.edit_ooe');
        Route::get('offices/delete/{id}',        'admin\OfficesController@delete')->name('office.delete');
        Route::get('offices/delete_ooe/{id}',        'admin\OfficesController@delete_ooe')->name('office.delete_ooe');
        Route::get('offices/categories',        'admin\OfficesController@categories')->name('office.categories');
        Route::post('offices/categories_store',        'admin\OfficesController@categories_store')->name('office.categories.store');
        Route::get('offices/categories_delete/{id}',        'admin\OfficesController@categories_delete')->name('office.categories.delete');
        Route::get('offices/expense_classes',        'admin\OfficesController@expense_classes')->name('office.expense_classes');
        Route::get('offices/object_expenditures',        'admin\OfficesController@object_expenditures')->name('office.object_expenditures');
        Route::get('offices/office_groups',        'admin\OfficesController@office_groups')->name('office.office_groups');
        Route::get('offices/create_office_group',        'admin\OfficesController@create_office_group')->name('office.create_office_group');
        Route::post('offices/store_office_group',        'admin\OfficesController@store_office_group')->name('office.store_office_group');
        Route::get('offices/edit_office_group/{id}',        'admin\OfficesController@edit_office_group')->name('office.edit_office_group');
        Route::post('offices/update_office_group/{id}',        'admin\OfficesController@update_office_group')->name('office.update_office_group');
        Route::get('offices/delete_office_group/{id}',        'admin\OfficesController@delete_office_group')->name('office.delete_office_group');
        Route::post('offices/store_main_office',        'admin\OfficesController@store_main_office')->name('office.store_main_office');
        Route::get('offices/create_main_office',        'admin\OfficesController@create_main_office')->name('office.create_main_office');
        Route::get('offices/delete_main_office/{id}',        'admin\OfficesController@delete_main_office')->name('office.delete_main_office');
        Route::get('offices/edit_main_office/{id}',        'admin\OfficesController@edit_main_office')->name('office.edit_main_office');
        Route::post('offices/update_main_office/{id}',        'admin\OfficesController@update_main_office')->name('office.update_main_office');
        Route::get('offices/expense_classes/load_ooes/{parent_id}',        'admin\OfficesController@load_ooes')->name('office.expense_classes.load_ooes');
        Route::get('offices/load_tags',        'admin\OfficesController@load_tags')->name('office.load_tags');
        Route::get('offices/load_expense_classes/{category_id}',        'admin\OfficesController@load_expense_classes')->name('office.load_expense_classes');

        // Allotments
        Route::get('allotments', 'admin\AllotmentController@index')->name('allotment.index');
        Route::get('allotments/create',        'admin\AllotmentController@create')->name('allotment.create');
        Route::post('allotments/store',        'admin\AllotmentController@store')->name('allotment.store');
        Route::get('allotments/edit/{id}',        'admin\AllotmentController@edit')->name('allotment.edit');
        Route::get('allotments/delete/{id}',        'admin\AllotmentController@delete')->name('allotment.delete');
        Route::post('allotments/update/{id}',        'admin\AllotmentController@update')->name('allotment.update');
        Route::get('allotments/bulk', 'admin\BulkAppropriationController@index')->name('bulk_appropriation.index');
        Route::get('allotments/bulk/download', 'admin\BulkAppropriationController@download')->name('bulk_appropriation.download');
        Route::post('allotments/bulk/upload', 'admin\BulkAppropriationController@upload')->name('bulk_appropriation.upload');
        Route::get('allotments/bulk/review', 'admin\BulkAppropriationController@review')->name('bulk_appropriation.review');
        Route::post('allotments/bulk/save', 'admin\BulkAppropriationController@save')->name('bulk_appropriation.save');

        // Reports
        Route::get('reports', 'admin\ReportsController@index')->name('reports.index');
        Route::get('reports/export', 'admin\ReportsController@export')->name('reports.export');

        // Media
        Route::prefix('media')->group(function () {
            Route::get('/',                 'MediaController@index')->name('media.folder.index');
            Route::get('/folder/store',     'MediaController@folderAdd')->name('media.folder.add');
            Route::post('/folder/update',   'MediaController@folderUpdate')->name('media.folder.update');
            Route::get('/folder',           'MediaController@folder')->name('media.folder');
            Route::post('/folder/move',     'MediaController@folderMove')->name('media.folder.move');
            Route::post('/folder/delete',   'MediaController@folderDelete')->name('media.folder.delete');
            Route::post('/file/store',      'MediaController@fileAdd')->name('media.file.add');
            Route::get('/file',             'MediaController@file');
            Route::post('/file/delete',     'MediaController@fileDelete')->name('media.file.delete');
            Route::post('/file/update',     'MediaController@fileUpdate')->name('media.file.update');
            Route::post('/file/move',       'MediaController@fileMove')->name('media.file.move');
            Route::post('/file/cropp',      'MediaController@cropp');
            Route::get('/file/copy',        'MediaController@fileCopy')->name('media.file.copy');
        });

        Route::resource('mail',        'MailController');
        Route::get('prepareSend/{id}',        'MailController@prepareSend')->name('prepareSend');
        Route::post('mailSend/{id}',        'MailController@send')->name('mailSend');
    });

    // Routes accessible by admin and super_admin only
    Route::group(['middleware' => ['role:admin|super_admin']], function () {
        // Users Management
        Route::resource('users',   'UsersController');
        Route::resource('bread',  'BreadController');

        // Menu Management
        Route::prefix('menu/element')->group(function () { 
            Route::get('/',             'MenuElementController@index')->name('menu.index');
            Route::get('/move-up',      'MenuElementController@moveUp')->name('menu.up');
            Route::get('/move-down',    'MenuElementController@moveDown')->name('menu.down');
            Route::get('/create',       'MenuElementController@create')->name('menu.create');
            Route::post('/store',       'MenuElementController@store')->name('menu.store');
            Route::get('/get-parents',  'MenuElementController@getParents');
            Route::get('/edit',         'MenuElementController@edit')->name('menu.edit');
            Route::post('/update',      'MenuElementController@update')->name('menu.update');
            Route::get('/show',         'MenuElementController@show')->name('menu.show');
            Route::get('/delete',       'MenuElementController@delete')->name('menu.delete');
        });
        Route::prefix('menu/menu')->group(function () { 
            Route::get('/',         'MenuController@index')->name('menu.menu.index');
            Route::get('/create',   'MenuController@create')->name('menu.menu.create');
            Route::post('/store',   'MenuController@store')->name('menu.menu.store');
            Route::get('/edit',     'MenuController@edit')->name('menu.menu.edit');
            Route::post('/update',  'MenuController@update')->name('menu.menu.update');
            Route::get('/delete',   'MenuController@delete')->name('menu.menu.delete');
        });
    });

    // Clear all cached files (same as: php artisan optimize:clear)
    Route::get('clear-cache', 'admin\UpdateController@clearCache')
        ->middleware('role:admin|super_admin')
        ->name('cache.clear');

    // Routes accessible by super_admin only
    Route::group(['middleware' => ['role:super_admin']], function () {
        // Settings
        Route::get('settings', 'admin\ProfileController@settings')->name('settings.index');
        Route::put('settings', 'admin\ProfileController@updateSettings')->name('settings.update');
        Route::delete('settings/logo', 'admin\ProfileController@removeLogo')->name('settings.logo.remove');
        Route::delete('settings/background', 'admin\ProfileController@removeBackground')->name('settings.background.remove');

        // Roles Management
        Route::resource('roles',        'RolesController');
        Route::get('/roles/move/move-up',      'RolesController@moveUp')->name('roles.up');
        Route::get('/roles/move/move-down',    'RolesController@moveDown')->name('roles.down');

        // Database Backup Routes
        Route::get('backups', 'admin\BackupController@index')->name('backup.index');
        Route::post('backups/create', 'admin\BackupController@create')->name('backup.create');
        Route::get('backups/download/{filename}', 'admin\BackupController@download')->name('backup.download');
        Route::delete('backups/delete/{filename}', 'admin\BackupController@delete')->name('backup.delete');
        Route::post('backups/restore/{filename}', 'admin\BackupController@restore')->name('backup.restore');

        // System Update Routes
        Route::get('updates', 'admin\UpdateController@index')->name('update.index');
        Route::post('updates/check', 'admin\UpdateController@check')->name('update.check');
        Route::post('updates/apply', 'admin\UpdateController@apply')->name('update.apply');
        Route::get('updates/status', 'admin\UpdateController@status')->name('update.status');
    });
});