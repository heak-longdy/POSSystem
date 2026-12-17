<?php

use App\Models\AppSetting;
use App\Support\AppSettingOption;
use Carbon\Carbon;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

// if (!function_exists('CRUD')) {
//     function CRUD($Controller, $routeName)
//     {
//         Route::group([
//             'prefix' => $routeName,
//             'as'     => $routeName . '-'
//         ], function () use ($Controller) {
//             Route::get('list/{status?}', [$Controller, 'index'])->name('list');
//             Route::get('create', [$Controller, 'onCreate'])->name('create');
//             Route::get('edit/{id?}', [$Controller, 'onEdit'])->name('edit');
//             Route::post('save/{id?}', [$Controller, 'Save'])->name('save');
//             Route::match(['get', 'post'], 'status/{id}/{status}', [$Controller, 'updateStatus'])->name('status');
//             Route::post('delete/{id?}', [$Controller, 'delete'])->name('delete');
//             Route::post('restore/{id?}', [$Controller, 'restore'])->name('restore');
//             Route::post('destroy/{id?}', [$Controller, 'destroy'])->name('destroy');

//             Route::get('change-password/{id?}', [$Controller, 'onChangePassword'])->name('change-password');
//             Route::post('save-password/{id?}', [$Controller, 'onSavePassword'])->name('save-password');

//             Route::get('permission/{id?}', [$Controller, 'onPermission'])->name('permission');
//             Route::post('save-permission/{id?}', [$Controller, 'onSavePermission'])->name('save-permission');

//             Route::get('export', [$Controller, 'export'])->name('export');
//         });
//     }
// }

function CRUD($Controller=null, $routeName=null){
    Route::group([
        'prefix' => $routeName,
        'as'     => $routeName . '-'
    ], function () use ($Controller) {
        Route::get('list/{status?}', [$Controller, 'index'])->name('list');
        Route::get('create', [$Controller, 'onCreate'])->name('create');
        Route::get('edit/{id?}', [$Controller, 'onEdit'])->name('edit');
        Route::post('save/{id?}', [$Controller, 'Save'])->name('save');
        Route::match(['get', 'post'], 'status/{id}/{status}', [$Controller, 'updateStatus'])->name('status');
        Route::post('delete/{id?}', [$Controller, 'delete'])->name('delete');
        Route::post('restore/{id?}', [$Controller, 'restore'])->name('restore');
        Route::post('destroy/{id?}', [$Controller, 'destroy'])->name('destroy');

        Route::get('change-password/{id?}', [$Controller, 'onChangePassword'])->name('change-password');
        Route::post('save-password/{id?}', [$Controller, 'onSavePassword'])->name('save-password');

        Route::get('permission/{id?}', [$Controller, 'onPermission'])->name('permission');
        Route::post('save-permission/{id?}', [$Controller, 'onSavePermission'])->name('save-permission');

        Route::get('export', [$Controller, 'export'])->name('export');
    });
}

function customUrl($url, $queryParam)
{
    $pattern = "/\?/i";
    $query = "";
    $i = 0;
    $parseUrl = parse_url($url, PHP_URL_QUERY);
    parse_str($parseUrl, $params);
    foreach (collect($queryParam) as $key => $value) {
       
        if (!isset($params[$key])) {
            if ($i == 0) {
                $hasQuery = preg_match($pattern, $url);
                if ($hasQuery < 1) {
                    $query .= '?' . $key . '=' . $value;
                } else {
                    $query .= '&' . $key . '=' . $value;
                }
            } else {
                $query .= '&' . $key . '=' . $value;
            }
        }
        $i++;
    }
    return $url ? $url . $query : '';
}

function routeActive(string $route)
{
    $arr = explode(',', $route);
    foreach ($arr as $item) {
        if (request()->is($item)) {
            return true;
        }
    }
    return false;
}

function findNumberOfMonth($StartDate="",$numberOfDays=0){
    $postDate = \Carbon\Carbon::parse($StartDate);  // Your PostDate
    // Add the number of days to the post date
    $endDate = $postDate->copy()->addDays($numberOfDays);

    // Calculate the total difference in days between PostDate and EndDate
    $daysDifference = $postDate->diffInDays($endDate);

    // Calculate the fractional months (using 30.44 days per month for average)
    $monthsDifference = $daysDifference / 30;
    return $monthsDifference;
}

function resData($data = null)
{
    return response()->json([
        'data' => $data,
        'message' => 'fetch_data_success',
        'error' => false,
    ], 200);
}

function resSuccess($message, $data = null, array $options = [])
{
    return response()->json([
        'message' => $message,
        'error' => false,
        'data' => $data,
        ...$options,
    ], 200);
}

function resFail($message, Exception $exception = null)
{
    $response = [
        'message' => $message,
        'error' => true,
    ];
    if ($exception) {
        $response['exception'] = [
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ];
    }
    return response()->json($response, 202);
}

function resValidate(MessageBag $message)
{
    $response = [
        'validate' => $message,
        'error' => true,
    ];
    return response()->json($response, 422);
}
function CheckRole($field)
{
    return Gate::check($field) ? true : false;
}
function createFormat($date, $format = null)
{
    if ($date == "currentDate") {
        return Carbon::now()->format($format);
    }
    return $date->format('Y-m-d');
}

if (!function_exists('app_setting')) {
    /**
     * Dynamically query an active AppSetting value by key, with optional fallback default.
     */
    function app_setting(string $key, mixed $default = null): mixed
    {
        return AppSetting::safeGetValue($key, $default);
    }
}

if (!function_exists('app_setting_options')) {
    /**
     * Dynamically query and parse key-label options from AppSetting by key.
     *
     * @param  array<int|string, AppSettingOption|string>  $defaults
     * @param  array<string, string>                       $labelMap
     * @return array<int, AppSettingOption>
     */
    function app_setting_options(string $key, array $defaults = [], array $labelMap = []): array
    {
        return AppSetting::getOptions($key, $defaults, $labelMap);
    }
}

if (!function_exists('app_setting_label')) {
    /**
     * Dynamically resolve a display label for a value stored under an AppSetting key.
     *
     * @param  array<int|string, AppSettingOption|string>  $defaults
     * @param  array<string, string>                       $labelMap
     */
    function app_setting_label(
        string $key,
        ?string $value,
        array $defaults = [],
        array $labelMap = [],
        string $emptyFallback = '--'
    ): string {
        return AppSetting::resolveOptionLabel($key, $value, $defaults, $labelMap, $emptyFallback);
    }
}
