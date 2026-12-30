<?php

namespace CoreBank\Master\Modules\Base;

/**
 * Padanan dari BasePenaltyParkReport ("Denda Parkir") di project lama --
 * reff_penalty dengan retribution_id = 1. Lihat AbstractPenaltyModule
 * untuk kolom/form bersama dengan PenaltyModule.
 */
class PenaltyParkModule extends AbstractPenaltyModule
{
    public function key(): string
    {
        return 'penalty_park';
    }

    protected function retributionIds(): array
    {
        return [1];
    }
}
