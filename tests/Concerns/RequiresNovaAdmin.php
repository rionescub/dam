<?php

namespace Tests\Concerns;

/**
 * For tests of Nova's own pages and API. They run with ADMIN_PANEL=nova
 * (the way back after the switch-over) and are skipped while Nova is off.
 * scripts/check-switch-over.sh runs the suite both ways.
 *
 * Use the trait for a class where every test needs Nova; call
 * skipUnlessNova() (SkipsUnlessNova) in single tests otherwise.
 */
trait RequiresNovaAdmin
{
    use SkipsUnlessNova;

    protected function setUpRequiresNovaAdmin(): void
    {
        $this->skipUnlessNova();
    }
}
