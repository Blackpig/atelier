<?php

namespace BlackpigCreatif\Atelier\Observers;

use BlackpigCreatif\Atelier\Models\AtelierBlock;
use BlackpigCreatif\Atelier\Support\BlockFileCleaner;

class AtelierBlockObserver
{
    public function updated(AtelierBlock $block): void
    {
        $block->clearCache();
    }

    // After the row is gone, so outside a transaction the block does not count as still using its own files.
    public function deleted(AtelierBlock $block): void
    {
        $block->clearCache();

        BlockFileCleaner::deleteAfterCommit(BlockFileCleaner::files($block->data), $block->getConnectionName());
    }
}
