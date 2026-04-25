<?php

namespace DcatPlus\Apidocs\Support;

class Utf8Sanitizer
{
    /**
     * @param mixed $data
     * @return mixed
     */
    public static function clean($data)
    {
        if (is_array($data)) {
            $cleaned = [];
            foreach ($data as $key => $value) {
                $cleanedKey = is_string($key) ? self::cleanString($key) : $key;
                $cleaned[$cleanedKey] = self::clean($value);
            }

            return $cleaned;
        }

        if (is_string($data)) {
            return self::cleanString($data);
        }

        return $data;
    }

    protected static function cleanString($value)
    {
        if ($value === '' || preg_match('//u', $value)) {
            return $value;
        }

        $converted = $value;

        if (function_exists('mb_convert_encoding')) {
            $converted = mb_convert_encoding($value, 'UTF-8', 'UTF-8,GB18030,GBK,GB2312,BIG5,ISO-8859-1');
        } elseif (function_exists('iconv')) {
            $tmp = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            if ($tmp !== false) {
                $converted = $tmp;
            }
        }

        if (! preg_match('//u', $converted)) {
            $converted = @preg_replace('/[^\x09\x0A\x0D\x20-\x7E\x{00A0}-\x{10FFFF}]/u', '', $converted);
        }

        return is_string($converted) ? $converted : '';
    }
}

