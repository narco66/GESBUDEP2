<?php

namespace App\Reports\Contracts;

use App\Models\Exercise;

interface ReportInterface
{
    public function code(): string;

    public function title(): string;

    public function description(): string;

    public function category(): string;

    public function permission(): string;

    /** @return array{headers: string[], rows: array<int, array<string, mixed>>, meta: array<string, mixed>} */
    public function generate(Exercise $exercise): array;
}
