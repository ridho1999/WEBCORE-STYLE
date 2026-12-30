<?php

namespace CoreBank\Master\Modules\Base;

/**
 * Padanan dari BasePenaltyReport ("Denda Retribusi") di project lama --
 * reff_penalty dengan retribution_id IN (2, 3). Lihat
 * AbstractPenaltyModule untuk kolom/form bersama dengan PenaltyParkModule.
 */
class PenaltyModule extends AbstractPenaltyModule
{
    public function key(): string
    {
        return 'penalty';
    }

    protected function retributionIds(): array
    {
        return [2, 3];
    }
}
