<?php

namespace App\Actions\Accounts;

use App\Game\Roster\AdventurerClass;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegisterAccount
{
    private const array STARTING_ROSTER = [
        'Osric Ironvale' => AdventurerClass::Warrior,
        'Maelin Dawnward' => AdventurerClass::Cleric,
        'Tavin Ashgrove' => AdventurerClass::Ranger,
        'Verena Runeveil' => AdventurerClass::Mage,
    ];

    public function handle(array $input): User
    {
        try {
            return DB::transaction(function () use ($input): User {
                $user = User::create([
                    'display_name' => $input['display_name'],
                    'email' => $input['email'],
                    'password' => Hash::make($input['password']),
                ]);

                $guild = $user->guild()->create(['name' => $input['guild_name']]);
                foreach (self::STARTING_ROSTER as $name => $class) {
                    $adventurer = $guild->adventurers()->make(['name' => $name, 'class_code' => $class]);
                    $adventurer->trait_codes = [];
                    $adventurer->save();
                }
                $user->setRelation('guild', $guild);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::where('email', $input['email'])->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'email'])]);
        }
    }
}
