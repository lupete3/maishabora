<?php

namespace App\Exports;

use App\Services\PayrollReportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel de la paie : masse salariale ou listing des salaires versés.
 * Reçoit le tableau préparé par PayrollReportService (même contenu que le PDF).
 */
class PayrollExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    /** Ligne des en-têtes : titre, période, note et une ligne vide avant. */
    private const LIGNE_ENTETES = 5;

    public function __construct(private array $rapport)
    {
    }

    /** Tout texte reste du texte (matricules à zéros, noms commençant par « = »). */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function array(): array
    {
        $r = $this->rapport;

        return [
            [mb_strtoupper($r['titre'])],
            ['Paiements : ' . $r['periode'] . ($r['recherche'] !== '' ? " | Recherche : {$r['recherche']}" : '')],
            [$r['note']],
            [null],
            array_column($r['colonnes'], 0),
            ...$r['lignes'],
            ...$r['totaux'],
        ];
    }

    public function title(): string
    {
        return $this->rapport['titre'];
    }

    public function styles(Worksheet $sheet): array
    {
        $entetes = self::LIGNE_ENTETES;
        $finLignes = $entetes + count($this->rapport['lignes']);
        $fin = $finLignes + count($this->rapport['totaux']);
        $derniere = Coordinate::stringFromColumnIndex(count($this->rapport['colonnes']));

        // Les lignes du haut débordent sur la largeur du tableau sans élargir la colonne A.
        foreach ([1, 2, 3] as $ligne) {
            $sheet->mergeCells("A{$ligne}:{$derniere}{$ligne}");
        }
        foreach ($this->rapport['colonnes'] as $i => [, $type]) {
            $c = Coordinate::stringFromColumnIndex($i + 1);
            if ($type !== PayrollReportService::TEXTE) {
                $sheet->getStyle("{$c}{$entetes}:{$c}{$fin}")->getAlignment()->setHorizontal(
                    $type === PayrollReportService::MONTANT ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_CENTER
                );
            }
            if ($type === PayrollReportService::MONTANT && $fin > $entetes) {
                $sheet->getStyle("{$c}" . ($entetes + 1) . ":{$c}{$fin}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
        }

        $sheet->getStyle("A{$entetes}:{$derniere}{$entetes}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1C206');
        $sheet->freezePane('A' . ($entetes + 1));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);

        $styles = [1 => ['font' => ['bold' => true, 'size' => 14]], 3 => ['font' => ['italic' => true]], $entetes => ['font' => ['bold' => true]]];
        for ($l = $finLignes + 1; $l <= $fin; $l++) {
            $styles[$l] = ['font' => ['bold' => true]];
        }

        return $styles;
    }
}
