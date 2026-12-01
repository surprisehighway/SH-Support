<?php

namespace surprisehighway\support;

use craft\base\Plugin as BasePlugin;
use surprisehighway\support\services\ReportService;

/**
 * Surprise Highway Support
 *
 * @property-read ReportService $report
 */
class Plugin extends BasePlugin
{
    public bool $hasCpSection = false;
    public bool $hasCpSettings = false;

    public static function config(): array
    {
        return [
            'components' => [
                'report' => ReportService::class,
            ],
        ];
    }

    public function getReport(): ReportService
    {
        return $this->get('report');
    }
}
