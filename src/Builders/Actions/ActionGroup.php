<?php

namespace Streams\Ui\Builders\Actions;

use Streams\Ui\Builders\Concerns\HasActions;

class ActionGroup extends Action
{
    use HasActions;

    /**
     * The group's actions flattened into a single list: a nested group
     * contributes its own flat actions in place of itself.
     *
     * @return array<int, Action>
     */
    public function getFlatActions(): array
    {
        $flat = [];

        foreach ($this->getActions() as $action) {
            if ($action instanceof self) {
                $flat = [...$flat, ...$action->getFlatActions()];

                continue;
            }

            $flat[] = $action;
        }

        return $flat;
    }
}
