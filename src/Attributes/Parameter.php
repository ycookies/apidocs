<?php

namespace DcatPlus\Apidocs\Attributes;

use Attribute;

#[Attribute(Attribute::IS_REPEATABLE | Attribute::TARGET_ALL)]
class Parameter
{
    public $required;

    /**
     * @param string $in query|path|header|cookie|body
     */
    public function __construct(
        public $in,
        public $name,
        public $description = null,
        $required = null,
        public $deprecated = false,
        public $type = null,
        public $format = null,
        public $infer = true,
        public $default = new MissingValue,
        public $example = new MissingValue,
        public $examples = []
    ) {
        $this->required = $required !== null ? $required : $this->in === 'path';
    }
}
