<?php

namespace Extensions\Magento\Controllers;

class MagentoDescriptionTemplateController extends \App\Http\Controllers\Channels\DescriptionTemplateController
{
    protected function channel(): string
    {
        return 'magento';
    }
}
