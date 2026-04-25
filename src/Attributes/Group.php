<?php

namespace DcatPlus\Apidocs\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Group
{
    public function __construct(
        public $name = null,
        public $description = null,
        public $weight = PHP_INT_MAX
    ) {}
}
