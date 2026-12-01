<?php

namespace Tests\Feature;

use App\Support\BackTo;
use Tests\TestCase;

class BackToTest extends TestCase
{
    public function test_only_a_path_in_the_app_is_kept(): void
    {
        $this->assertSame('/catalog/products?page=2&q=red%20bag', BackTo::safe('/catalog/products?page=2&q=red%20bag', '/x'));

        foreach ([null, '', 'catalog', 'https://evil.test', '//evil.test', '/\\evil.test', "/\t/evil.test", "/\n/evil.test",
            "/ /evil.test", "/\x7f/evil.test", '/catalog\\..\\evil', 'javascript:alert(1)'] as $bad) {
            $this->assertSame('/x', BackTo::safe($bad, '/x'), var_export($bad, true));
        }
    }
}
