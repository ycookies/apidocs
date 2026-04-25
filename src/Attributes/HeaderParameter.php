<?php

namespace DcatPlus\Apidocs\Attributes;

use Attribute;

#[Attribute(Attribute::IS_REPEATABLE | Attribute::TARGET_ALL)]
class HeaderParameter extends Parameter
{
    public function __construct(
        $name,
        $description = null,
        $required = null,
        $deprecated = false,
        $type = null,
        $format = null,
        $infer = true,
        $default = new MissingValue,
        $example = new MissingValue,
        $examples = []
    ) {
        parent::__construct('header', $name, $description, $required, $deprecated, $type, $format, $infer, $default, $example, $examples);
    }
}
