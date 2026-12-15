<?php
declare(strict_types=1);

namespace Crowd\Attribute;

use Attribute;

/**
 * Everybody may open this action (or all actions of this controller),
 * also guests:
 *
 *     #[PublicAccess]
 *     public function view(string $slug) { ... }
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class PublicAccess
{
}
