<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add user')
                ->using(function (array $data) {
                    $user = new User;
                    $user->forceFill($data + [
                        // A new user joins the country in the URL unless a superadmin picked another
                        'current_team_id' => auth()->user()->current_team_id,
                    ]);
                    $user->save();

                    return $user;
                }),
        ];
    }

    public function getTabs(): array
    {
        $role = fn (array $roles) => fn (Builder $query) => $query->whereIn('role', $roles);

        return [
            'all' => Tab::make('Everyone'),
            'participants' => Tab::make('Participants')->modifyQueryUsing($role(['contestant', 'teacher', 'user'])),
            'judges' => Tab::make('Judges')->modifyQueryUsing($role(['judge'])),
            'staff' => Tab::make('Organizers and admins')->modifyQueryUsing($role(['organizer', 'admin', 'superadmin'])),
        ];
    }
}
