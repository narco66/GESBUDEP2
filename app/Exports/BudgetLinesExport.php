<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel des lignes budgétaires filtrées (mêmes données que /budget/lignes).
 */
class BudgetLinesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /** @param  Collection<int, \App\Models\BudgetLine>  $lines */
    public function __construct(private Collection $lines)
    {
    }

    public function collection(): Collection
    {
        return $this->lines->map(fn ($line) => [
            $line->is_pap ? 'PAP' : 'Hors PAP',
            $line->code,
            $line->label,
            $line->is_pap
                ? ($line->papItem?->rbmNode?->code ?? '')
                : ($line->economicItem?->account_code ?? ''),
            $line->fundingSource?->code ?? '',
            (float) $line->bal_revised,
            (float) $line->bal_executed,
            (float) $line->bal_available,
        ]);
    }

    public function headings(): array
    {
        return ['Type', 'Code', 'Libellé', 'Nature / Activité', 'Source', 'Révisé (FCFA)', 'Exécuté (FCFA)', 'Disponible (FCFA)'];
    }

    public function title(): string
    {
        return 'Budget';
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
