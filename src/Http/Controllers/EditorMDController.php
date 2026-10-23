<?php

namespace Dcat\Admin\Http\Controllers;

use Dcat\Admin\Support\EditorUpload;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EditorMDController
{
    public function upload(Request $request)
    {
        try {
            return ['success' => 1, 'url' => EditorUpload::store($request, 'markdown', 'editormd-image-file')];
        } catch (ValidationException $exception) {
            return response()->json(['success' => 0, 'message' => $exception->validator->errors()->first()], 422);
        }
    }
}
