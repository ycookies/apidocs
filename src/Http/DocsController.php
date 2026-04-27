<?php

namespace DcatPlus\Apidocs\Http;

use DcatPlus\Apidocs\Generators\OpenApiGenerator;
use DcatPlus\Apidocs\Support\Utf8Sanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocsController
{
    public function passwordForm()
    {
        return view('apidocs::password', [
            'uiUrl' => url(ltrim(config('apidocs.ui_path', config('apidocs.route.docs', 'docs/apidocs')), '/')),
            'error' => session('apidocs_password_error'),
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $inputPassword = (string) $request->input('password', '');
        $viewPassword = (string) config('apidocs.view_password', '');

        if ($viewPassword !== '' && hash_equals($viewPassword, $inputPassword)) {
            $request->session()->put('apidocs.unlocked', true);

            return redirect()->to(url(ltrim(config('apidocs.ui_path', config('apidocs.route.docs', 'docs/apidocs')), '/')));
        }

        return redirect()
            ->route('apidocs.password.form')
            ->with('apidocs_password_error', '密码不正确');
    }

    public function json(OpenApiGenerator $generator)
    {
        $spec = Utf8Sanitizer::clean($generator->generate(config('apidocs', [])));

        return new JsonResponse($spec, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function ui(OpenApiGenerator $generator)
    {
        $config = config('apidocs', []);
        $spec = Utf8Sanitizer::clean($generator->generate($config));

        return view('apidocs::index', [
            'spec' => $spec,
            'config' => $config,
            'jsonUrl' => url(ltrim(config('apidocs.json_path', config('apidocs.route.json', 'docs/apidocs.json')), '/')),
        ]);
    }
}
