<?php

namespace Streams\Ui\Livewire\Pages;

/**
 * The page contract of ADR 0019 rule 1: a page extends this and composes its
 * screen through getComponents(). The component view ships inside the package
 * (ui::livewire.pages.panel) instead of defaulting to nothing, so a freshly
 * onboarded app renders panel pages without running `vendor:publish --tag=ui`.
 */
abstract class PanelPage extends Page
{
    protected static string $layout = 'ui::layouts.panel';

    protected static string $view = 'ui::livewire.pages.panel';

    /**
     * What this page shows. Pages override this to compose builders; the
     * default view renders each component in order.
     */
    public function getComponents(): array
    {
        return [];
    }
}
