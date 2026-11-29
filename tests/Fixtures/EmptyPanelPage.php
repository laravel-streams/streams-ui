<?php

namespace Streams\Ui\Tests\Fixtures;

use Streams\Ui\Livewire\Pages\PanelPage;

/**
 * A rule-1 page that composes nothing, to prove the default view renders an
 * empty composition instead of erroring.
 */
class EmptyPanelPage extends PanelPage
{
    protected static ?string $slug = 'empty-panel-page';
}
