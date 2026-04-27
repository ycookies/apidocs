<?php

namespace DcatPlus\Apidocs\Generators;

use DcatPlus\Apidocs\Parsers\DocBlockParser;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionAttribute;
use ReflectionException;
use ReflectionFunction;
use ReflectionMethod;
use Throwable;

class OpenApiGenerator
{
    /** @var Router */
    protected $router;

    /** @var DocBlockParser */
    protected $parser;
    /** @var array<string, mixed> */
    protected $config = [];

    public function __construct(Router $router, DocBlockParser $parser)
    {
        $this->router = $router;
        $this->parser = $parser;
    }

    public function generate(array $config = [])
    {
        $this->config = $config;

        $paths = [];
        $useBearerAuth = false;
        $generationErrors = [];

        foreach ($this->router->getRoutes() as $route) {
            try {
                $uri = ltrim($route->uri(), '/');
                if (! $this->shouldIncludeRoute($route, $config, $uri)) {
                    continue;
                }

                $action = $route->getAction();
                $doc = $this->extractDocComment($action);
                $parsed = $this->parser->parse($doc);
                if (! $this->shouldIncludeParsedOperation($parsed, $config)) {
                    continue;
                }

                $methods = array_values(array_filter($route->methods(), function ($method) {
                    return ! in_array(strtoupper($method), ['HEAD', 'OPTIONS']);
                }));

                if (! count($methods)) {
                    continue;
                }

                $openApiPath = $this->normalizeOpenApiPath($uri, $config);
                if (! isset($paths[$openApiPath])) {
                    $paths[$openApiPath] = [];
                }

                foreach ($methods as $method) {
                    $lowerMethod = strtolower($method);
                    $operation = $this->buildOperation($route, $route->uri(), $action, $parsed, strtoupper($method));
                    if ($this->operationUsesBearerAuth($operation)) {
                        $useBearerAuth = true;
                    }
                    $paths[$openApiPath][$lowerMethod] = $operation;
                }
            } catch (Throwable $e) {
                $generationErrors[] = [
                    'uri' => method_exists($route, 'uri') ? $route->uri() : null,
                    'action' => $route->getActionName(),
                    'message' => $e->getMessage(),
                ];
                continue;
            }
        }

        $spec = [
            'openapi' => '3.0.3',
            'info' => [
                'title' => isset($config['info']['title']) ? $config['info']['title'] : config('app.name', 'Laravel').' API Docs',
                'version' => isset($config['info']['version']) ? $config['info']['version'] : '1.0.0',
                'description' => isset($config['info']['description']) ? $config['info']['description'] : '',
            ],
            'servers' => $this->makeServers(isset($config['servers']) ? $config['servers'] : [], $config),
            'tags' => $this->makeTags($paths, $config),
            'paths' => $this->sortPathsByTags($paths, $config),
        ];

        if ($useBearerAuth) {
            $spec['components'] = [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'JWT',
                    ],
                ],
            ];
        }

        if (count($generationErrors)) {
            $spec['x-apidocs-errors'] = $generationErrors;
        }

        return $spec;
    }

    protected function shouldIncludeParsedOperation(array $parsed, array $config)
    {
        if (empty($parsed['internal'])) {
            return true;
        }

        return (bool) data_get($config, 'scan.include_internal', false);
    }

    protected function shouldIncludeRoute($route, array $config, $uri)
    {
        if (Str::startsWith($uri, '_') || Str::startsWith($uri, 'telescope')) {
            return false;
        }

        if (! $this->matchDomain($route, isset($config['api_domain']) ? $config['api_domain'] : null)) {
            return false;
        }

        $apiPath = trim((string) (isset($config['api_path']) ? $config['api_path'] : ''), '/');
        if ($apiPath !== '') {
            return Str::startsWith($uri, $apiPath.'/') || $uri === $apiPath;
        }

        $prefixes = isset($config['scan']['prefixes']) ? $config['scan']['prefixes'] : ['api'];
        if (! count($prefixes)) {
            return true;
        }

        foreach ($prefixes as $prefix) {
            $prefix = trim($prefix, '/');
            if ($prefix === '' || Str::startsWith($uri, $prefix.'/') || $uri === $prefix) {
                return true;
            }
        }

        return false;
    }

    protected function matchDomain($route, $apiDomain)
    {
        if (! $apiDomain) {
            return true;
        }

        $apiHost = parse_url((string) $apiDomain, PHP_URL_HOST) ?: $apiDomain;
        $routeDomain = method_exists($route, 'domain') ? $route->domain() : null;
        if (! $routeDomain && method_exists($route, 'getDomain')) {
            $routeDomain = $route->getDomain();
        }

        if (! $routeDomain) {
            return true;
        }

        return strtolower((string) $routeDomain) === strtolower((string) $apiHost);
    }

    protected function extractDocComment(array $action)
    {
        if (isset($action['uses']) && $action['uses'] instanceof \Closure) {
            $reflection = new ReflectionFunction($action['uses']);
            return $reflection->getDocComment() ?: '';
        }

        if (isset($action['controller']) && is_string($action['controller']) && strpos($action['controller'], '@') !== false) {
            list($class, $method) = explode('@', $action['controller']);

            if (class_exists($class) && method_exists($class, $method)) {
                $reflection = new ReflectionMethod($class, $method);
                return $reflection->getDocComment() ?: '';
            }
        }

        return '';
    }

    protected function buildOperation($route, $routeUri, array $action, array $parsed, $httpMethod)
    {
        $attributesMeta = $this->extractScrambleAttributesMeta($action);
        if ($attributesMeta['group']) {
            $parsed['group'] = $attributesMeta['group'];
            $parsed['groupDescription'] = $attributesMeta['groupDescription'];
            $parsed['groupWeight'] = $attributesMeta['groupWeight'];
        }
        $parsed['queryParams'] = $this->mergeParams($parsed['queryParams'], $attributesMeta['queryParams']);
        $parsed['pathParams'] = $this->mergeParams($parsed['pathParams'], $attributesMeta['pathParams']);
        $parsed['headerParams'] = $this->mergeParams($parsed['headerParams'], $attributesMeta['headerParams']);
        $parsed['bodyParams'] = $this->mergeParams($parsed['bodyParams'], $attributesMeta['bodyParams']);

        $inferred = $this->inferValidationParams($action, $httpMethod);
        $parsed['queryParams'] = $this->mergeParams($parsed['queryParams'], $inferred['queryParams']);
        $parsed['bodyParams'] = $this->mergeParams($parsed['bodyParams'], $inferred['bodyParams']);

        $parameters = $this->makePathParameters($routeUri, $parsed['pathParams']);

        foreach ($parsed['queryParams'] as $qp) {
            $parameters[] = $this->toParameter('query', $qp);
        }

        foreach ($parsed['headerParams'] as $hp) {
            $parameters[] = $this->toParameter('header', $hp);
        }

        $responses = [];
        if (count($parsed['responses'])) {
            foreach ($parsed['responses'] as $resp) {
                $response = [
                    'description' => $resp['description'],
                ];

                if (! is_null($resp['example'])) {
                    $response['content'] = [
                        'application/json' => [
                            'example' => $resp['example'],
                        ],
                    ];
                }

                $responses[(string) $resp['status']] = $response;
            }
        } else {
            $responses['200'] = ['description' => 'OK'];
        }

        $operation = [
            'operationId' => $this->makeOperationId($action, $routeUri),
            'summary' => $parsed['summary'] ?: $routeUri,
            'description' => $parsed['description'],
            'tags' => [$parsed['group'] ?: $this->guessTag($action)],
            'parameters' => $parameters,
            'responses' => $responses,
        ];

        if ($parsed['group'] && (! is_null($parsed['groupDescription']) || ! is_null($parsed['groupWeight']))) {
            $operation['x-apidocs-group'] = array_filter([
                'name' => $parsed['group'],
                'description' => $parsed['groupDescription'],
                'weight' => $parsed['groupWeight'],
            ], function ($value) {
                return ! is_null($value);
            });
        }

        if ($parsed['deprecated']) {
            $operation['deprecated'] = true;
        }

        $isExplicitUnauthenticated = $parsed['authenticated'] === false;
        $authByMiddleware = $this->routeUsesAuthMiddleware($route);
        $defaultAuthenticated = (bool) data_get($this->config, 'auth.default_authenticated', true);
        $requiresAuth = ! $isExplicitUnauthenticated && (
            $parsed['authenticated'] === true
            || ($parsed['authenticated'] === null && ($defaultAuthenticated || $authByMiddleware))
        );

        if ($isExplicitUnauthenticated) {
            // Scramble-like behavior: explicitly mark this operation as not requiring auth.
            $operation['security'] = [];
        } elseif ($requiresAuth) {
            $operation['security'] = [['bearerAuth' => []]];
            if (! isset($responses['401'])) {
                $operation['responses']['401'] = ['description' => 'Unauthorized'];
            }
        }

        if (count($parsed['bodyParams'])) {
            $properties = [];
            $required = [];
            $example = [];

            foreach ($parsed['bodyParams'] as $bp) {
                $properties[$bp['name']] = [
                    'description' => $bp['description'],
                ] + $bp['schema'];

                if ($bp['required']) {
                    $required[] = $bp['name'];
                }

                if (! is_null($bp['example'])) {
                    $example[$bp['name']] = $bp['example'];
                }
            }

            $schema = [
                'type' => 'object',
                'properties' => $properties,
            ];

            if (count($required)) {
                $schema['required'] = $required;
            }

            $body = [
                'required' => count($required) > 0,
                'content' => [
                    'application/json' => [
                        'schema' => $schema,
                    ],
                ],
            ];

            if (count($example)) {
                $body['content']['application/json']['example'] = $example;
            }

            $operation['requestBody'] = $body;
        }

        return $operation;
    }

    /**
     * Read DcatPlus Apidocs PHP attributes.
     *
     * @return array{
     *   group: string|null,
     *   groupDescription: string|null,
     *   groupWeight: int|null,
     *   queryParams: array<int, array<string, mixed>>,
     *   pathParams: array<int, array<string, mixed>>,
     *   headerParams: array<int, array<string, mixed>>,
     *   bodyParams: array<int, array<string, mixed>>
     * }
     */
    protected function extractScrambleAttributesMeta(array $action)
    {
        $meta = [
            'group' => null,
            'groupDescription' => null,
            'groupWeight' => null,
            'queryParams' => [],
            'pathParams' => [],
            'headerParams' => [],
            'bodyParams' => [],
        ];

        if (! isset($action['controller']) || ! is_string($action['controller']) || strpos($action['controller'], '@') === false) {
            return $meta;
        }

        list($class, $method) = explode('@', $action['controller']);
        if (! class_exists($class) || ! method_exists($class, $method)) {
            return $meta;
        }

        try {
            $classReflection = new ReflectionClass($class);
            $methodReflection = new ReflectionMethod($class, $method);
        } catch (ReflectionException $e) {
            return $meta;
        }

        // PHP < 8 does not support attributes reflection API.
        if (! method_exists($classReflection, 'getAttributes') || ! method_exists($methodReflection, 'getAttributes')) {
            $meta = array_merge($meta, $this->extractGroupMetaFromSourceFallback($classReflection, $methodReflection));
            return $meta;
        }

        // Group can be defined on class or method (method has priority).
        $classGroup = $this->extractGroupMetaFromAttributes($classReflection->getAttributes());
        $methodGroup = $this->extractGroupMetaFromAttributes($methodReflection->getAttributes());
        $group = $methodGroup['group'] ? $methodGroup : $classGroup;
        $meta['group'] = $group['group'];
        $meta['groupDescription'] = $group['groupDescription'];
        $meta['groupWeight'] = $group['groupWeight'];
        if (! $meta['group']) {
            $meta = array_merge($meta, $this->extractGroupMetaFromSourceFallback($classReflection, $methodReflection));
        }

        foreach ($methodReflection->getAttributes() as $attribute) {
            $name = $attribute->getName();
            $args = $attribute->getArguments();

            if ($name === 'DcatPlus\\Apidocs\\Attributes\\QueryParameter') {
                $meta['queryParams'][] = $this->makeParamFromScrambleAttributeArgs($args, 'query');
            } elseif ($name === 'DcatPlus\\Apidocs\\Attributes\\PathParameter') {
                $meta['pathParams'][] = $this->makeParamFromScrambleAttributeArgs($args, 'path');
            } elseif ($name === 'DcatPlus\\Apidocs\\Attributes\\HeaderParameter') {
                $meta['headerParams'][] = $this->makeParamFromScrambleAttributeArgs($args, 'header');
            } elseif ($name === 'DcatPlus\\Apidocs\\Attributes\\BodyParameter') {
                $meta['bodyParams'][] = $this->makeParamFromScrambleAttributeArgs($args, 'body');
            } elseif ($name === 'DcatPlus\\Apidocs\\Attributes\\Parameter') {
                $in = isset($args['in']) ? (string) $args['in'] : (isset($args[0]) ? (string) $args[0] : 'query');
                $param = $this->makeParamFromScrambleAttributeArgs($args, $in, true);
                if ($in === 'path') {
                    $meta['pathParams'][] = $param;
                } elseif ($in === 'header') {
                    $meta['headerParams'][] = $param;
                } elseif ($in === 'body') {
                    $meta['bodyParams'][] = $param;
                } else {
                    $meta['queryParams'][] = $param;
                }
            }
        }

        return $meta;
    }

    /**
     * @param  ReflectionAttribute[]  $attributes
     */
    protected function extractGroupMetaFromAttributes(array $attributes)
    {
        $meta = $this->emptyGroupMeta();

        foreach ($attributes as $attribute) {
            if ($attribute->getName() !== 'DcatPlus\\Apidocs\\Attributes\\Group') {
                continue;
            }

            $args = $attribute->getArguments();
            $name = isset($args['name']) ? $args['name'] : (isset($args[0]) ? $args[0] : null);
            if (is_string($name) && trim($name) !== '') {
                $description = isset($args['description']) ? $args['description'] : (isset($args[1]) ? $args[1] : null);
                $weight = isset($args['weight']) ? $args['weight'] : (isset($args[2]) ? $args[2] : null);

                $meta['group'] = trim($name);
                $meta['groupDescription'] = is_string($description) && trim($description) !== '' ? trim($description) : null;
                $meta['groupWeight'] = is_numeric($weight) ? (int) $weight : null;

                return $meta;
            }
        }

        return $meta;
    }

    protected function extractGroupMetaFromSourceFallback(ReflectionClass $classReflection, ReflectionMethod $methodReflection)
    {
        $methodGroup = $this->extractGroupMetaNearLine(
            (string) $methodReflection->getFileName(),
            (int) $methodReflection->getStartLine()
        );
        if ($methodGroup['group']) {
            return $methodGroup;
        }

        return $this->extractGroupMetaNearLine(
            (string) $classReflection->getFileName(),
            (int) $classReflection->getStartLine()
        );
    }

    protected function extractGroupMetaNearLine($file, $startLine)
    {
        $meta = $this->emptyGroupMeta();

        if (! $file || ! is_file($file) || $startLine <= 1) {
            return $meta;
        }

        $lines = @file($file);
        if (! is_array($lines)) {
            return $meta;
        }

        $from = max(1, $startLine - 8);
        $to = $startLine - 1;
        if ($to < $from) {
            return $meta;
        }

        for ($i = $to; $i >= $from; $i--) {
            $line = trim((string) $lines[$i - 1]);
            if ($line === '') {
                continue;
            }

            if (preg_match('/#\\[\\s*(?:\\\\?DcatPlus\\\\Apidocs\\\\Attributes\\\\)?Group\\s*\\((.*?)\\)\\s*\\]/u', $line, $m)) {
                return $this->parseGroupMetaFromSourceArgs(isset($m[1]) ? $m[1] : '');
            }

            if (strpos($line, '#[') === false && strpos($line, '//') !== 0 && strpos($line, '/*') !== 0 && strpos($line, '*') !== 0) {
                break;
            }
        }

        return $meta;
    }

    protected function emptyGroupMeta()
    {
        return [
            'group' => null,
            'groupDescription' => null,
            'groupWeight' => null,
        ];
    }

    protected function parseGroupMetaFromSourceArgs($rawArgs)
    {
        $meta = $this->emptyGroupMeta();
        $args = str_getcsv((string) $rawArgs, ',', "'", '\\');
        if (count($args) === 1 && strpos((string) $rawArgs, '"') !== false) {
            $args = str_getcsv((string) $rawArgs, ',', '"', '\\');
        }

        $name = isset($args[0]) ? trim((string) $args[0], " \t\n\r\0\x0B\"'") : '';
        if ($name === '') {
            return $meta;
        }

        $description = isset($args[1]) ? trim((string) $args[1], " \t\n\r\0\x0B\"'") : '';
        $weight = isset($args[2]) ? trim((string) $args[2], " \t\n\r\0\x0B\"'") : null;

        $meta['group'] = $name;
        $meta['groupDescription'] = $description !== '' ? $description : null;
        $meta['groupWeight'] = is_numeric($weight) ? (int) $weight : null;

        return $meta;
    }

    /**
     * Convert DcatPlus Apidocs Parameter args to apidocs format.
     *
     * @param  array<int|string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function makeParamFromScrambleAttributeArgs(array $args, $in = 'query', $isGenericParameter = false)
    {
        $name = isset($args['name']) ? $args['name'] : (isset($args[$isGenericParameter ? 1 : 0]) ? $args[$isGenericParameter ? 1 : 0] : 'param');
        $description = isset($args['description']) ? $args['description'] : (isset($args[$isGenericParameter ? 2 : 1]) ? $args[$isGenericParameter ? 2 : 1] : '');
        $required = isset($args['required']) ? $args['required'] : (isset($args[$isGenericParameter ? 3 : 2]) ? $args[$isGenericParameter ? 3 : 2] : null);
        $type = isset($args['type']) ? $args['type'] : (isset($args[$isGenericParameter ? 5 : 4]) ? $args[$isGenericParameter ? 5 : 4] : 'string');
        $example = isset($args['example']) ? $args['example'] : (isset($args[$isGenericParameter ? 9 : 8]) ? $args[$isGenericParameter ? 9 : 8] : null);

        $requiredResolved = is_null($required)
            ? ($in === 'path')
            : (bool) $required;

        return [
            'name' => (string) $name,
            'required' => $requiredResolved,
            'description' => is_string($description) ? $description : '',
            'schema' => $this->normalizeSchemaFromTypeHint(is_string($type) && $type !== '' ? $type : 'string'),
            'example' => $this->normalizeAttributeValue($example),
        ];
    }

    protected function normalizeSchemaFromTypeHint($type)
    {
        $type = strtolower(trim((string) $type));

        if ($type === '') {
            return ['type' => 'string'];
        }

        if (substr($type, -2) === '[]') {
            $itemType = substr($type, 0, -2);
            return [
                'type' => 'array',
                'items' => [
                    'type' => $this->normalizeOpenApiPrimitiveType($itemType),
                ],
            ];
        }

        return [
            'type' => $this->normalizeOpenApiPrimitiveType($type),
        ];
    }

    protected function normalizeOpenApiPrimitiveType($type)
    {
        $type = strtolower(trim((string) $type));

        $map = [
            'int' => 'integer',
            'integer' => 'integer',
            'float' => 'number',
            'double' => 'number',
            'number' => 'number',
            'bool' => 'boolean',
            'boolean' => 'boolean',
            'array' => 'array',
            'object' => 'object',
            'string' => 'string',
        ];

        return isset($map[$type]) ? $map[$type] : 'string';
    }

    protected function normalizeAttributeValue($value)
    {
        if (is_object($value)) {
            $className = get_class($value);
            if (substr($className, -12) === 'MissingValue') {
                return null;
            }
        }

        return $value;
    }

    protected function operationUsesBearerAuth(array $operation)
    {
        if (! isset($operation['security']) || ! is_array($operation['security'])) {
            return false;
        }

        foreach ($operation['security'] as $securityRequirement) {
            if (is_array($securityRequirement) && array_key_exists('bearerAuth', $securityRequirement)) {
                return true;
            }
        }

        return false;
    }

    protected function routeUsesAuthMiddleware($route)
    {
        if (! is_object($route) || ! method_exists($route, 'gatherMiddleware')) {
            return false;
        }

        $middlewares = $route->gatherMiddleware();
        if (! is_array($middlewares)) {
            return false;
        }

        foreach ($middlewares as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if ($middleware === 'auth' || strpos($middleware, 'auth:') === 0) {
                return true;
            }
        }

        return false;
    }

    protected function mergeParams(array $explicit, array $inferred)
    {
        if (! count($explicit)) {
            return $inferred;
        }

        if (! count($inferred)) {
            return $explicit;
        }

        $explicitNames = [];
        foreach ($explicit as $param) {
            if (isset($param['name'])) {
                $explicitNames[$param['name']] = true;
            }
        }

        foreach ($inferred as $param) {
            if (! isset($param['name']) || isset($explicitNames[$param['name']])) {
                continue;
            }

            $explicit[] = $param;
        }

        return $explicit;
    }

    protected function inferValidationParams(array $action, $httpMethod)
    {
        $params = [
            'queryParams' => [],
            'bodyParams' => [],
        ];

        $reflection = $this->getActionReflection($action);
        if (! $reflection) {
            return $params;
        }

        $rulesEntries = $this->extractValidateRulesEntries($reflection);
        if (! count($rulesEntries)) {
            return $params;
        }

        $target = in_array(strtoupper($httpMethod), ['GET', 'DELETE']) ? 'queryParams' : 'bodyParams';

        foreach ($rulesEntries as $entry) {
            $params[$target][] = [
                'name' => $entry['name'],
                'schema' => $entry['schema'],
                'required' => $entry['required'],
                'description' => $entry['description'],
                'example' => $entry['example'],
            ];
        }

        return $params;
    }

    protected function getActionReflection(array $action)
    {
        if (isset($action['uses']) && $action['uses'] instanceof \Closure) {
            return new ReflectionFunction($action['uses']);
        }

        if (isset($action['controller']) && is_string($action['controller']) && strpos($action['controller'], '@') !== false) {
            list($class, $method) = explode('@', $action['controller']);
            if (class_exists($class) && method_exists($class, $method)) {
                try {
                    return new ReflectionMethod($class, $method);
                } catch (ReflectionException $e) {
                    return null;
                }
            }
        }

        return null;
    }

    protected function extractValidateRulesEntries($reflection)
    {
        if (! method_exists($reflection, 'getFileName')) {
            return [];
        }

        $file = $reflection->getFileName();
        if (! $file || ! is_file($file)) {
            return [];
        }

        $startLine = method_exists($reflection, 'getStartLine') ? (int) $reflection->getStartLine() : 0;
        $endLine = method_exists($reflection, 'getEndLine') ? (int) $reflection->getEndLine() : 0;
        if ($startLine <= 0 || $endLine <= 0 || $endLine < $startLine) {
            return [];
        }

        $sourceLines = file($file);
        if (! is_array($sourceLines)) {
            return [];
        }

        $methodSource = implode('', array_slice($sourceLines, $startLine - 1, $endLine - $startLine + 1));
        if ($methodSource === '') {
            return [];
        }

        $methodSource = $this->stripNonDocComments($methodSource);

        $entries = [];
        $offset = 0;
        while (($validatePos = strpos($methodSource, '->validate(', $offset)) !== false) {
            $firstArrayOpen = strpos($methodSource, '[', $validatePos);
            if ($firstArrayOpen === false) {
                $offset = $validatePos + 10;
                continue;
            }

            $rulesArray = $this->extractBracketBlock($methodSource, $firstArrayOpen, '[', ']');
            if ($rulesArray === '') {
                $offset = $validatePos + 10;
                continue;
            }

            foreach ($this->parseRulesArrayEntries($rulesArray) as $entry) {
                $entries[$entry['name']] = $entry;
            }

            $offset = $firstArrayOpen + strlen($rulesArray);
        }

        return array_values($entries);
    }

    protected function stripNonDocComments($source)
    {
        if (! is_string($source) || $source === '') {
            return '';
        }

        $tokens = token_get_all("<?php\n".$source);
        $cleaned = '';

        foreach ($tokens as $token) {
            if (is_array($token)) {
                if ($token[0] === T_OPEN_TAG) {
                    continue;
                }

                if ($token[0] === T_COMMENT) {
                    $cleaned .= str_repeat("\n", substr_count($token[1], "\n"));
                    continue;
                }

                $cleaned .= $token[1];
                continue;
            }

            $cleaned .= $token;
        }

        return $cleaned;
    }

    protected function extractBracketBlock($source, $startPos, $open, $close)
    {
        $length = strlen($source);
        if ($startPos < 0 || $startPos >= $length || $source[$startPos] !== $open) {
            return '';
        }

        $depth = 0;
        $inString = false;
        $stringQuote = '';
        $escape = false;

        for ($i = $startPos; $i < $length; $i++) {
            $char = $source[$i];

            if ($inString) {
                if ($escape) {
                    $escape = false;
                    continue;
                }
                if ($char === '\\') {
                    $escape = true;
                    continue;
                }
                if ($char === $stringQuote) {
                    $inString = false;
                    $stringQuote = '';
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $inString = true;
                $stringQuote = $char;
                continue;
            }

            if ($char === $open) {
                $depth++;
            } elseif ($char === $close) {
                $depth--;
                if ($depth === 0) {
                    return substr($source, $startPos, $i - $startPos + 1);
                }
            }
        }

        return '';
    }

    protected function parseRulesArrayEntries($rulesArray)
    {
        $entries = [];

        $pattern = '/(?:(\/\*\*[\s\S]*?\*\/)\s*)?[\'"]([^\'"]+)[\'"]\s*=>\s*(\'(?:\\\\\'|[^\'])*\'|"(?:\\\\"|[^"])*"|\\[(?:[^\\[\\]]|\\[[^\\[\\]]*\\])*\\])/m';
        preg_match_all($pattern, $rulesArray, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $doc = isset($match[1]) ? $match[1] : '';
            $field = isset($match[2]) ? $match[2] : '';
            $ruleRaw = isset($match[3]) ? trim($match[3]) : '';
            if ($field === '' || $ruleRaw === '') {
                continue;
            }

            $rules = $this->normalizeRules($ruleRaw);
            $entries[] = [
                'name' => $field,
                'required' => in_array('required', $rules) && ! in_array('nullable', $rules),
                'schema' => $this->rulesToSchema($rules),
                'description' => $this->extractDescriptionFromDoc($doc),
                'example' => $this->extractDefaultFromDoc($doc),
            ];
        }

        return $entries;
    }

    protected function normalizeRules($ruleRaw)
    {
        $ruleRaw = trim($ruleRaw);
        $rules = [];

        if ($ruleRaw === '') {
            return $rules;
        }

        if ($ruleRaw[0] === "'" || $ruleRaw[0] === '"') {
            $ruleRaw = trim($ruleRaw, "'\"");
            $parts = explode('|', $ruleRaw);
        } elseif ($ruleRaw[0] === '[') {
            preg_match_all('/[\'"]([^\'"]+)[\'"]/', $ruleRaw, $matchedRules);
            $parts = isset($matchedRules[1]) ? $matchedRules[1] : [];
        } else {
            $parts = [$ruleRaw];
        }

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $rules[] = $part;
        }

        return $rules;
    }

    protected function rulesToSchema(array $rules)
    {
        $schema = ['type' => 'string'];

        foreach ($rules as $rule) {
            if ($rule === 'integer' || $rule === 'int') {
                $schema['type'] = 'integer';
            } elseif ($rule === 'numeric') {
                $schema['type'] = 'number';
            } elseif ($rule === 'boolean' || $rule === 'bool') {
                $schema['type'] = 'boolean';
            } elseif ($rule === 'array') {
                $schema['type'] = 'array';
            } elseif (strpos($rule, 'in:') === 0) {
                $enums = explode(',', substr($rule, 3));
                $schema['enum'] = array_map('trim', $enums);
            }
        }

        return $schema;
    }

    protected function extractDescriptionFromDoc($doc)
    {
        if (! is_string($doc) || trim($doc) === '') {
            return '';
        }

        $lines = preg_split('/\R/', $doc);
        if (! is_array($lines)) {
            return '';
        }

        foreach ($lines as $line) {
            $line = trim($line);
            $line = preg_replace('/^\/\*\*\s?/', '', $line);
            $line = preg_replace('/^\*\/?\s?/', '', $line);
            $line = trim((string) $line);

            if ($line === '' || strpos($line, '@') === 0) {
                continue;
            }

            return $line;
        }

        return '';
    }

    protected function extractDefaultFromDoc($doc)
    {
        if (! is_string($doc) || trim($doc) === '') {
            return null;
        }

        if (! preg_match('/@default\s+([^\r\n]+)/i', $doc, $matches)) {
            return null;
        }

        $raw = trim($matches[1]);
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        if (is_numeric($raw)) {
            return strpos($raw, '.') !== false ? (float) $raw : (int) $raw;
        }

        $lower = strtolower($raw);
        if ($lower === 'true') {
            return true;
        }
        if ($lower === 'false') {
            return false;
        }

        return trim($raw, "'\"");
    }

    protected function toParameter($in, array $param)
    {
        $parameter = [
            'name' => $param['name'],
            'in' => $in,
            'required' => (bool) $param['required'],
            'description' => $param['description'],
            'schema' => $param['schema'],
        ];

        if (! is_null($param['example'])) {
            $parameter['example'] = $param['example'];
        }

        return $parameter;
    }

    protected function makePathParameters($routeUri, array $docPathParams)
    {
        preg_match_all('/\{([^}]+)\}/', $routeUri, $matches);

        $docMap = [];
        foreach ($docPathParams as $pp) {
            $docMap[$pp['name']] = $pp;
        }

        $parameters = [];
        foreach ($matches[1] as $rawName) {
            $name = str_replace('?', '', $rawName);
            $fromDoc = isset($docMap[$name]) ? $docMap[$name] : null;

            $parameters[] = [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'description' => $fromDoc ? $fromDoc['description'] : '',
                'schema' => $fromDoc ? $fromDoc['schema'] : ['type' => 'string'],
            ];
        }

        return $parameters;
    }

    protected function makeOperationId(array $action, $routeUri)
    {
        if (isset($action['controller']) && is_string($action['controller'])) {
            return str_replace(['\\', '@'], '_', $action['controller']);
        }

        return 'route_'.str_replace(['/', '{', '}', '-'], '_', trim($routeUri, '/'));
    }

    protected function guessTag(array $action)
    {
        if (isset($action['controller']) && is_string($action['controller']) && strpos($action['controller'], '@') !== false) {
            list($class) = explode('@', $action['controller']);
            $segments = explode('\\', $class);
            $name = end($segments);
            return str_replace('Controller', '', $name) ?: 'Default';
        }

        return 'Default';
    }

    protected function makeServers(array $servers, array $config = [])
    {
        if (count($servers)) {
            $normalized = [];
            foreach ($servers as $name => $url) {
                if (is_array($url) && isset($url['url'])) {
                    $normalized[] = $url;
                    continue;
                }

                if (is_string($url)) {
                    $normalized[] = [
                        'description' => is_string($name) ? $name : 'Server',
                        'url' => $this->makeAbsoluteUrl($url, isset($config['api_domain']) ? $config['api_domain'] : null),
                    ];
                }
            }

            if (count($normalized)) {
                return $normalized;
            }
        }

        $apiPath = isset($config['api_path']) ? trim((string) $config['api_path'], '/') : '';
        $apiDomain = isset($config['api_domain']) ? $config['api_domain'] : null;

        return [
            [
                'url' => $this->makeAbsoluteUrl($apiPath, $apiDomain),
                'description' => 'Default Server',
            ],
        ];
    }

    protected function makeTags(array $paths, array $config)
    {
        $seen = [];
        foreach ($paths as $pathItem) {
            foreach ($pathItem as $operation) {
                if (! is_array($operation) || empty($operation['tags']) || ! is_array($operation['tags'])) {
                    continue;
                }

                foreach ($operation['tags'] as $tag) {
                    $tag = trim((string) $tag);
                    if ($tag !== '') {
                        if (! isset($seen[$tag])) {
                            $seen[$tag] = [
                                'name' => $tag,
                                'description' => null,
                                'weight' => null,
                            ];
                        }

                        $groupMeta = isset($operation['x-apidocs-group']) && is_array($operation['x-apidocs-group'])
                            ? $operation['x-apidocs-group']
                            : [];

                        if (isset($groupMeta['description']) && ! $seen[$tag]['description']) {
                            $seen[$tag]['description'] = (string) $groupMeta['description'];
                        }

                        if (isset($groupMeta['weight']) && is_numeric($groupMeta['weight'])) {
                            $weight = (int) $groupMeta['weight'];
                            if (is_null($seen[$tag]['weight']) || $weight < $seen[$tag]['weight']) {
                                $seen[$tag]['weight'] = $weight;
                            }
                        }
                    }
                }
            }
        }

        $tags = array_values($seen);
        usort($tags, function ($left, $right) {
            return $this->compareGroupMeta($left, $right);
        });

        return array_values(array_map(function ($item) {
            $tag = ['name' => $item['name']];
            if ($item['description']) {
                $tag['description'] = $item['description'];
            }

            return $tag;
        }, $tags));
    }

    protected function sortPathsByTags(array $paths, array $config)
    {
        uksort($paths, function ($leftPath, $rightPath) use ($paths) {
            $leftGroup = $this->firstPathGroupMeta($paths[$leftPath]);
            $rightGroup = $this->firstPathGroupMeta($paths[$rightPath]);
            $tagCompare = $this->compareGroupMeta($leftGroup, $rightGroup);

            if ($tagCompare !== 0) {
                return $tagCompare;
            }

            return strcmp((string) $leftPath, (string) $rightPath);
        });

        foreach ($paths as $path => $pathItem) {
            uksort($pathItem, function ($leftMethod, $rightMethod) {
                $order = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head', 'trace'];
                $leftIndex = array_search($leftMethod, $order, true);
                $rightIndex = array_search($rightMethod, $order, true);

                $leftIndex = $leftIndex === false ? 999 : $leftIndex;
                $rightIndex = $rightIndex === false ? 999 : $rightIndex;

                if ($leftIndex === $rightIndex) {
                    return strcmp((string) $leftMethod, (string) $rightMethod);
                }

                return $leftIndex < $rightIndex ? -1 : 1;
            });
            $paths[$path] = $pathItem;
        }

        return $paths;
    }

    protected function firstPathGroupMeta(array $pathItem)
    {
        foreach ($pathItem as $operation) {
            if (is_array($operation) && ! empty($operation['tags']) && is_array($operation['tags'])) {
                $meta = [
                    'name' => (string) reset($operation['tags']),
                    'description' => null,
                    'weight' => null,
                ];

                if (isset($operation['x-apidocs-group']) && is_array($operation['x-apidocs-group'])) {
                    if (isset($operation['x-apidocs-group']['description'])) {
                        $meta['description'] = (string) $operation['x-apidocs-group']['description'];
                    }
                    if (isset($operation['x-apidocs-group']['weight']) && is_numeric($operation['x-apidocs-group']['weight'])) {
                        $meta['weight'] = (int) $operation['x-apidocs-group']['weight'];
                    }
                }

                return $meta;
            }
        }

        return [
            'name' => 'Default',
            'description' => null,
            'weight' => null,
        ];
    }

    protected function compareGroupMeta(array $left, array $right)
    {
        $leftWeight = isset($left['weight']) && is_numeric($left['weight']) ? (int) $left['weight'] : PHP_INT_MAX;
        $rightWeight = isset($right['weight']) && is_numeric($right['weight']) ? (int) $right['weight'] : PHP_INT_MAX;

        if ($leftWeight !== $rightWeight) {
            return $leftWeight < $rightWeight ? -1 : 1;
        }

        return strcmp((string) $left['name'], (string) $right['name']);
    }

    protected function makeAbsoluteUrl($path, $domain = null)
    {
        $path = trim((string) $path, '/');

        if ($domain && preg_match('#^https?://#i', (string) $domain)) {
            $base = rtrim((string) $domain, '/');
        } else {
            $base = $domain ?: config('app.url', '');
            $base = rtrim((string) $base, '/');
            if ($base !== '' && ! preg_match('#^https?://#i', $base)) {
                $scheme = parse_url((string) config('app.url', ''), PHP_URL_SCHEME) ?: 'http';
                $base = $scheme.'://'.$base;
            }
        }

        if ($base === '') {
            $base = '/';
        }

        if ($path === '') {
            return rtrim($base, '/');
        }

        return rtrim($base, '/').'/'.$path;
    }

    protected function normalizeOpenApiPath($uri, array $config = [])
    {
        $normalized = preg_replace('/\{([^}]+)\?\}/', '{$1}', (string) $uri);
        $normalized = ltrim((string) $normalized, '/');

        $apiPath = trim((string) (isset($config['api_path']) ? $config['api_path'] : ''), '/');
        if ($apiPath !== '') {
            if ($normalized === $apiPath) {
                return '/';
            }

            $prefix = $apiPath.'/';
            if (strpos($normalized, $prefix) === 0) {
                $normalized = substr($normalized, strlen($prefix));
            }
        }

        return '/'.ltrim($normalized, '/');
    }
}
