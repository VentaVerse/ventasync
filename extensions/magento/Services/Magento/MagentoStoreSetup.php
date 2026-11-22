<?php

namespace Extensions\Magento\Services\Magento;

use Extensions\Magento\Models\MagentoStore;

class MagentoStoreSetup
{
    public function __construct(private MagentoCategorySync $categories)
    {
    }

    public function categories(MagentoStore $store): array
    {
        $r = $this->categories->run($store);
        $n = (int) ($r['fetched'] ?? 0);

        return ['ok' => $n > 0, 'count' => $n, 'message' => (string) $r['message']];
    }
}
