<?php

namespace Streams\Ui\Tests\Fixtures;

use Streams\Ui\Builders\Headings\Heading;
use Streams\Ui\Builders\Containers\Card;
use Streams\Ui\Livewire\Pages\PanelPage;

/**
 * A page written exactly as ADR 0019 rule 1 prescribes: it extends the Streams
 * UI panel page and composes its screen through getComponents() — it declares
 * no view of its own. Used to prove a fresh app renders panel pages without
 * publishing any views.
 */
class ComposedPanelPage extends PanelPage
{
    protected static ?string $slug = 'composed-panel-page';

    public function getComponents(): array
    {
        return [
            Heading::make('Composed Panel Heading')->priority('h1'),
            Card::make()->components([
                Heading::make('Composed Card Body'),
            ]),
        ];
    }
}
