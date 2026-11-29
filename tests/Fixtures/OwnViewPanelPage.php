<?php

namespace Streams\Ui\Tests\Fixtures;

use Streams\Ui\Livewire\Pages\PanelPage;

/**
 * A page that declares its OWN view — the only way a page could render before
 * PanelPage shipped a default. Used to show the panel-layout chrome failure is
 * independent of how a page's view is resolved.
 */
class OwnViewPanelPage extends PanelPage
{
    protected static ?string $slug = 'own-view-page';

    protected static string $view = 'test-view';
}
