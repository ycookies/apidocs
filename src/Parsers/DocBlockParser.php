<?php

namespace DcatPlus\Apidocs\Parsers;

use Illuminate\Support\Str;

class DocBlockParser
{
    public function parse($doc)
    {
        $parsed = [
            'summary' => null,
            'description' => null,
            'group' => null,
            'queryParams' => [],
            'pathParams' => [],
            'headerParams' => [],
            'bodyParams' => [],
            'responses' => [],
            'authenticated' => null,
            'deprecated' => false,
            'internal' => false,
            'groupDescription' => null,
            'groupWeight' => null,
        ];

        if (! $doc || ! is_string($doc)) {
            return $parsed;
        }

        $lines = preg_split('/\R/u', $doc);
        $cleanLines = [];

        foreach ($lines as $line) {
            $line = trim($line);
            $line = preg_replace('/^\/\*\*\s?/', '', $line);
            $line = preg_replace('/^\*\/?\s?/', '', $line);
            $line = trim($line);
            if ($line !== '' && $line !== '*/') {
                $cleanLines[] = $line;
            }
        }

        $descLines = [];

        foreach ($cleanLines as $line) {
            if (Str::startsWith($line, '@queryParam ')) {
                $parsed['queryParams'][] = $this->parseParamLine(substr($line, 12), 'query');
                continue;
            }

            if (Str::startsWith($line, '@urlParam ')) {
                $parsed['pathParams'][] = $this->parseParamLine(substr($line, 10), 'path');
                continue;
            }

            if (Str::startsWith($line, '@header ')) {
                $parsed['headerParams'][] = $this->parseParamLine(substr($line, 8), 'header');
                continue;
            }

            if (Str::startsWith($line, '@bodyParam ')) {
                $parsed['bodyParams'][] = $this->parseParamLine(substr($line, 11), 'body');
                continue;
            }

            if (Str::startsWith($line, '@response ')) {
                $parsed['responses'][] = $this->parseResponseLine(substr($line, 10));
                continue;
            }

            if (Str::startsWith($line, '@authenticated')) {
                $parsed['authenticated'] = true;
                continue;
            }

            if (Str::startsWith($line, '@unauthenticated')) {
                $parsed['authenticated'] = false;
                continue;
            }

            if (Str::startsWith($line, '@deprecated')) {
                $parsed['deprecated'] = true;
                continue;
            }

            if (Str::startsWith($line, '@internal')) {
                $parsed['internal'] = true;
                continue;
            }

            if (Str::startsWith($line, '@')) {
                continue;
            }

            $normalizedLine = $this->normalizeSummaryLine($line);
            if ($normalizedLine !== '') {
                $descLines[] = $normalizedLine;
            }
        }

        if (count($descLines)) {
            $parsed['summary'] = $descLines[0];
            if (count($descLines) > 1) {
                $parsed['description'] = implode("\n", array_slice($descLines, 1));
            }
        }

        // Fallback: avoid meaningless summary like "?" or "�"
        if ($this->isBrokenSummary($parsed['summary'])) {
            if (! empty($parsed['description'])) {
                $descLines = preg_split('/\R/u', (string) $parsed['description']);
                $firstDesc = is_array($descLines) && isset($descLines[0]) ? $this->normalizeSummaryLine($descLines[0]) : '';
                $parsed['summary'] = $firstDesc ?: 'API Endpoint';
                $parsed['description'] = is_array($descLines) && count($descLines) > 1
                    ? implode("\n", array_slice($descLines, 1))
                    : null;
            } else {
                $parsed['summary'] = 'API Endpoint';
            }
        }

        return $parsed;
    }

    protected function normalizeSummaryLine($line)
    {
        $line = trim((string) $line);
        if ($line === '') {
            return '';
        }

        if (! preg_match('//u', $line)) {
            return '';
        }

        // drop UTF-8 replacement chars produced by broken source bytes
        $line = str_replace("\xEF\xBF\xBD", '', $line);
        $line = trim($line);

        return $line;
    }

    protected function isBrokenSummary($summary)
    {
        if (! is_string($summary)) {
            return true;
        }

        $summary = trim($summary);

        if ($summary !== '' && ! preg_match('//u', $summary)) {
            return true;
        }

        return $summary === '' || $summary === '?' || $summary === '�';
    }

    protected function parseParamLine($line, $in)
    {
        $line = trim($line);
        $segments = preg_split('/\s+/', $line, 3);

        $name = isset($segments[0]) ? $segments[0] : 'param';
        $typeRaw = isset($segments[1]) ? $segments[1] : 'string';
        $description = isset($segments[2]) ? $segments[2] : '';

        $required = Str::contains($description, 'required');
        $example = $this->extractExample($description);

        return [
            'in' => $in,
            'name' => $name,
            'schema' => $this->normalizeSchema($typeRaw),
            'required' => $required,
            'description' => trim(str_replace(['required', 'optional'], '', preg_replace('/example\s*:\s*.+$/i', '', $description))),
            'example' => $example,
        ];
    }

    protected function parseResponseLine($line)
    {
        $line = trim($line);
        $segments = preg_split('/\s+/', $line, 2);
        $status = isset($segments[0]) && is_numeric($segments[0]) ? (int) $segments[0] : 200;
        $body = isset($segments[1]) ? trim($segments[1]) : '';

        $example = null;
        if ($body !== '') {
            $decoded = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $example = $decoded;
            } else {
                $example = $body;
            }
        }

        return [
            'status' => $status,
            'description' => $this->statusDescription($status),
            'example' => $example,
        ];
    }

    protected function statusDescription($status)
    {
        $map = [
            200 => 'OK',
            201 => 'Created',
            204 => 'No Content',
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            422 => 'Validation Error',
            500 => 'Server Error',
        ];

        return isset($map[$status]) ? $map[$status] : 'Response';
    }

    protected function extractExample($description)
    {
        if (! preg_match('/example\s*:\s*(.+)$/i', $description, $matches)) {
            return null;
        }

        $raw = trim($matches[1]);

        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        if (is_numeric($raw)) {
            return Str::contains($raw, '.') ? (float) $raw : (int) $raw;
        }

        $lower = strtolower($raw);
        if ($lower === 'true') {
            return true;
        }
        if ($lower === 'false') {
            return false;
        }

        return trim($raw, "\"'");
    }

    protected function normalizeSchema($type)
    {
        $type = strtolower(trim($type));

        if (Str::endsWith($type, '[]')) {
            $itemType = substr($type, 0, -2);
            return [
                'type' => 'array',
                'items' => [
                    'type' => $this->normalizeType($itemType),
                ],
            ];
        }

        return [
            'type' => $this->normalizeType($type),
        ];
    }

    protected function normalizeType($type)
    {
        $type = strtolower(trim($type));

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
}
