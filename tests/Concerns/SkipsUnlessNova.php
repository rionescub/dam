<?php

namespace Tests\Concerns;

trait SkipsUnlessNova
{
    protected function skipUnlessNova(): void
    {
        if (config('admin.panel') !== 'nova') {
            $this->markTestSkipped('Nova is off (ADMIN_PANEL=filament): run with ADMIN_PANEL=nova.');
        }
    }
}
