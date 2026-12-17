<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Usuario del sistema (tabla "users" creada por migración en store.fdb).
 * Se autentica con username + password usando el login propio de Laravel.
 *
 * @property int $id
 * @property string $username
 * @property string $name
 */
class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    protected $connection = 'firebird';

    protected $fillable = [
        'username',
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /** Los usuarios se guardan en mayúsculas, como REGISTRO.NICK del sistema actual. */
    public function setUsernameAttribute(string $valor): void
    {
        $this->attributes['username'] = mb_strtoupper(trim($valor));
    }
}
