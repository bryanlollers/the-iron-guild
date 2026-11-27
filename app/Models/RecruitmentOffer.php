<?php

namespace App\Models;

use App\Game\Roster\AdventurerClass;
use App\Game\Roster\AdventurerTraits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'class_code', 'level', 'cost_gold', 'trait_codes', 'special_recruit'])]
class RecruitmentOffer extends Model
{
    public $timestamps = false;

    public function hiringFee(): int
    {
        return $this->cost_gold + AdventurerTraits::recruitmentSurcharge($this->trait_codes ?? [], $this->cost_gold);
    }

    protected function casts(): array
    {
        return ['class_code' => AdventurerClass::class, 'level' => 'integer', 'cost_gold' => 'integer', 'trait_codes' => 'array', 'special_recruit' => 'boolean'];
    }
}
