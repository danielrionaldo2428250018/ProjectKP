<?php

namespace App\Http\Middleware;

use App\Support\HadirRuntime;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class HadirContext
{
    public function handle(Request $request, Closure $next)
    {
        HadirRuntime::load();
        $_SESSION = $request->session()->get('hadir', []);
        $_GET = $request->query->all();
        $_POST = $request->request->all();
        $_SERVER['REQUEST_METHOD'] = $request->method();
        $_SERVER['REQUEST_URI'] = $request->getRequestUri();
        $_SERVER['REMOTE_ADDR'] = $request->ip();
        $_FILES = [];
        foreach ($request->allFiles() as $key => $file) {
            if ($file instanceof UploadedFile) {
                $_FILES[$key] = ['tmp_name' => $file->getPathname(), 'name' => $file->getClientOriginalName(), 'error' => $file->getError(), 'size' => $file->getSize(), 'type' => $file->getMimeType()];
            }
        }
        $cache = &holiday_cache();
        $cache = [];
        try {
            try {
                return $next($request);
            } catch (HttpResponseException $e) {
                return $e->getResponse();
            }
        } finally {
            $request->session()->put('hadir', $_SESSION);
            global $conn;
            if ($conn instanceof \mysqli) {
                $conn->rollback();
                $conn->close();
            }$conn = null;
        }
    }
}
