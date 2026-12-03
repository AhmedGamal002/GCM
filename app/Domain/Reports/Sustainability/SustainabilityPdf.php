<?php

namespace App\Domain\Reports\Sustainability;

/**
 * Draws the sustainability report's own pages with DomPDF (resources/views/tenant/reports/sustainability/pdf):
 * the cover + general summary as one file, and each letter as its own file — so the trips' documents can be merged
 * right after their letter (StreamingPdfMerger). Few pages each, so DomPDF stays fast.
 */
final class SustainabilityPdf
{
    /** @param array<string, mixed> $report SustainabilityReportContent::build() */
    public static function front(array $report): string
    {
        return self::render(['section' => 'front', 'report' => $report]);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $letter  one of $report['figures']['letters']
     */
    public static function letter(array $report, array $letter): string
    {
        return self::render(['section' => 'letter', 'report' => $report, 'letter' => $letter]);
    }

    private static function render(array $data): string
    {
        return app('dompdf.wrapper')
            ->setPaper('a4')
            ->loadView('tenant.reports.sustainability.pdf', $data)
            ->output();
    }
}
