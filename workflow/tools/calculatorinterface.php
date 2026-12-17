<?php

namespace Workflow\Tools;

interface CalculatorInterface
{
    /** Return Alfred items, or an empty array if the input belongs to another calculator. */
    public function processQuery(): array;
}
