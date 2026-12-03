<?php

namespace Streams\Ui\Tests\Builders\Tables;

use Livewire\Component;
use Streams\Ui\Tests\UiTestCase;
use Streams\Ui\Builders\Tables\Table;
use Streams\Ui\Livewire\Tables\InteractsWithTable;
use Streams\Ui\Builders\Tables\BulkActions\BulkAction;
use Streams\Ui\Builders\Tables\BulkActions\BulkActionGroup;

/**
 * The grouped example in docs/bulk-actions.md, run the way a reader copies it. The page
 * promises `->groupedBulkActions([BulkActionGroup::make('Export')->actions([...])])`, so
 * the group has to survive registration as a group for the header to render one dropdown,
 * while its own actions stay reachable by name for mounting, and the table still has to
 * switch row selection on because a bulk action exists.
 */
class BulkActionsTest extends UiTestCase
{
    protected function getTestLivewireComponent(): Component
    {
        $component = new class extends Component
        {
            use InteractsWithTable;
        };

        return $component;
    }

    protected function getTestTable(): Table
    {
        $component = $this->getTestLivewireComponent();

        $component->bootedInteractsWithTable();

        return $component->getTable();
    }

    /** @test */
    public function it_handles_grouped_bulk_actions_as_documented()
    {
        $table = $this->getTestTable();

        $table->groupedBulkActions([
            BulkActionGroup::make('Export')->actions([
                BulkAction::make('csv')->action(fn () => null),
            ]),
        ]);

        $bulkActions = $table->getBulkActions();

        $this->assertCount(1, $bulkActions, 'the group is registered as one entry, not unwrapped into its actions');
        $this->assertInstanceOf(BulkActionGroup::class, reset($bulkActions));

        $flat = $table->getFlatBulkActions();

        $this->assertArrayHasKey('csv', $flat, 'the grouped action is keyed by name so the table can mount it');
        $this->assertInstanceOf(BulkAction::class, $flat['csv']);
        $this->assertSame($table, $flat['csv']->getTable());

        $this->assertTrue($table->isSelectionEnabled(), 'a visible bulk action turns row selection on');
    }
}
