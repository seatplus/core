<?php

declare(strict_types=1);

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

namespace Seatplus\Eveapi\Models\Character;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Unguarded]
class CharacterRole extends Model
{
    use HasFactory;

    /**
     * @var string
     */
    protected $primaryKey = 'character_id';

    protected array $rolesArray = [
        'Account_Take_1', 'Account_Take_2', 'Account_Take_3', 'Account_Take_4', 'Account_Take_5', 'Account_Take_6',
        'Account_Take_7', 'Accountant', 'Auditor', 'Communications_Officer', 'Config_Equipment', 'Config_Starbase_Equipment',
        'Container_Take_1', 'Container_Take_2', 'Container_Take_3', 'Container_Take_4', 'Container_Take_5', 'Container_Take_6',
        'Container_Take_7', 'Contract_Manager', 'Diplomat', 'Director', 'Factory_Manager', 'Fitting_Manager', 'Hangar_Query_1',
        'Hangar_Query_2', 'Hangar_Query_3', 'Hangar_Query_4', 'Hangar_Query_5', 'Hangar_Query_6', 'Hangar_Query_7',
        'Hangar_Take_1', 'Hangar_Take_2', 'Hangar_Take_3', 'Hangar_Take_4', 'Hangar_Take_5', 'Hangar_Take_6', 'Hangar_Take_7',
        'Junior_Accountant', 'Personnel_Manager', 'Rent_Factory_Facility', 'Rent_Office', 'Rent_Research_Facility',
        'Security_Officer', 'Starbase_Defense_Operator', 'Starbase_Fuel_Technician', 'Station_Manager', 'Trader',
    ];

    /** @return BelongsTo<CharacterInfo, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(CharacterInfo::class, 'character_id', 'character_id');
    }

    public function hasRole(string $scope, string $role): bool
    {
        return array_intersect($this->rolesGranting([$role]), $this->$scope ?? []) !== [];
    }

    /**
     * @param  Builder<CharacterRole>  $query
     * @param  string|array<string>  $roles
     * @return Builder<CharacterRole>
     */
    #[Scope]
    protected function withRole(Builder $query, string $column, string|array $roles): Builder
    {
        return $query->where(function (Builder $query) use ($column, $roles): void {
            // Without a known role nothing matches.
            $query->whereRaw('false');

            foreach ($this->rolesGranting((array) $roles) as $role) {
                $query->orWhereJsonContains($column, $role);
            }
        });
    }

    /**
     * @param  array<string>  $roles
     * @return array<string>
     */
    private function rolesGranting(array $roles): array
    {
        $knownRoles = array_intersect($roles, $this->rolesArray);

        return $knownRoles === [] ? [] : array_unique([...$knownRoles, 'Director']);
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'character_id' => 'integer',
            'roles' => 'array',
            'roles_at_base' => 'array',
            'roles_at_hq' => 'array',
            'roles_at_other' => 'array',
        ];
    }
}
