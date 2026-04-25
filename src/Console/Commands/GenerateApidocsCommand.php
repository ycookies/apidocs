<?php

namespace DcatPlus\Apidocs\Console\Commands;

use DcatPlus\Apidocs\Generators\OpenApiGenerator;
use DcatPlus\Apidocs\Support\Utf8Sanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateApidocsCommand extends Command
{
    protected $signature = 'apidocs:generate {--path= : Output JSON path}';

    protected $description = 'Generate OpenAPI document from route/controller annotations.';

    public function handle(OpenApiGenerator $generator)
    {
        $config = config('apidocs', []);
        $spec = Utf8Sanitizer::clean($generator->generate($config));

        $targetPath = $this->option('path') ?: (isset($config['export_path']) ? $config['export_path'] : storage_path('app/apidocs.json'));
        File::put($targetPath, json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

        $this->info('API docs generated: '.$targetPath);

        return 0;
    }
}
