<?php

namespace Extensions\OpenCart\Controllers;

class OpenCartWatermarkTemplateController extends \App\Http\Controllers\Channels\WatermarkTemplateController
{
    protected function channel(): string
    {
        return 'opencart';
    }
}
