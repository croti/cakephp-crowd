<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * A user's profile: picture and short text.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $avatar File name in the avatar folder
 * @property string|null $bio
 * @property bool $public Whether the public profile page is shown
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \Crowd\Model\Entity\User $user
 */
class Profile extends Entity
{
    /**
     * Forms set the text, a new picture (`avatar_file`, an upload),
     * `avatar_remove` and `public` (the user's own choice; the management
     * pages leave it out); never the user or the stored file name.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'bio' => true,
        'avatar_file' => true,
        'avatar_remove' => true,
        'public' => true,
    ];
}
