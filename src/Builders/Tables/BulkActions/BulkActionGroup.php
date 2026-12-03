<?php

namespace Streams\Ui\Builders\Tables\BulkActions;

use Streams\Ui\Builders\Tables\Table;
use Streams\Ui\Builders\Actions\ActionGroup;
use Streams\Ui\Builders\Tables\Concerns\BelongsToTable;

class BulkActionGroup extends ActionGroup
{
    use BelongsToTable;

    /**
     * Store the table and hand it to each child action that belongs to one,
     * so a nested BulkAction resolves `table` and Livewire through the group.
     */
    public function table(Table $table): static
    {
        $this->table = $table;

        foreach ($this->getActions() as $action) {
            if (method_exists($action, 'table')) {
                $action->table($table);
            }
        }

        return $this;
    }
}
