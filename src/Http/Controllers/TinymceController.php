<?php

namespace Dcat\Admin\Http\Controllers;

use Dcat\Admin\Support\EditorUpload;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TinymceController
{
    public function upload(Request $request)
    {
        try {
            return ['location' => EditorUpload::store($request, 'tinymce', 'file')];
        } catch (ValidationException $exception) {
            return response()->json(['error' => ['message' => $exception->validator->errors()->first()]], 422);
        }
    }
}
