<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    protected function envelope(Request $request, $data, $error = null, int $status = 200)
    {
        return response()->json([
            'data' => $data,
            'meta' => ['request_id' => $request->attributes->get('request_id')],
            'error' => $error,
        ], $status);
    }
}
