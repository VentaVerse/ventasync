<?php

namespace Extensions\OpenCart\Controllers;

class OpenCartDescriptionTemplateController extends \App\Http\Controllers\Channels\DescriptionTemplateController
{
    protected function channel(): string
    {
        return 'opencart';
    }
}
