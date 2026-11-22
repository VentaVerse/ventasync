<?php

namespace Extensions\Magento\Controllers;

class MagentoWatermarkTemplateController extends \App\Http\Controllers\Channels\WatermarkTemplateController
{
    protected function channel(): string
    {
        return 'magento';
    }
}
