<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Nova;
use Marshmallow\ButtonField\Contracts\OnClickInterface;

Route::post('/{resourceName}/{resourceId}', function ($resourceName, $resourceId, NovaRequest $request) {

    $resourceClass = Nova::resourceForKey($resourceName);
    abort_if(is_null($resourceClass), 404);

    $model = $resourceClass::newModel()->findOrFail($resourceId);
    (new $resourceClass($model))->authorizeToView($request);

    // The action class is sent as an encrypted token that the field
    // definition created. A class name from the request is never used.
    try {
        $action_class_name = Crypt::decryptString((string) $request->input('action_class'));
    } catch (DecryptException $exception) {
        abort(403);
    }

    abort_unless(
        class_exists($action_class_name) && is_subclass_of($action_class_name, OnClickInterface::class),
        403
    );

    $action_class = new $action_class_name;

    try {
        $action_class->execute(
            $model,
            $request->button_value,
            $request->button_key
        );
        return [
            'success' => true,
            'message' => $action_class->success(),
        ];
    } catch (Exception $exception) {
        return [
            'success' => false,
            'message' => $action_class->error($exception),
        ];
    }
});
