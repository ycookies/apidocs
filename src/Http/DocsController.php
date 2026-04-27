<?php

namespace DcatPlus\Apidocs\Http;

use DcatPlus\Apidocs\Generators\OpenApiGenerator;
use DcatPlus\Apidocs\Support\Utf8Sanitizer;
use Illuminate\Http\JsonResponse;

class DocsController
{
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
