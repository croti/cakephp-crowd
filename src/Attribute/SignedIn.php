<?php
declare(strict_types=1);

namespace Crowd\Attribute;

use Attribute;

/**
 * Every signed-in user may open this action (or all actions of this
 * controller), whatever their roles:
 *
 *     #[SignedIn]
 *     class DashboardController extends AppController { ... }
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class SignedIn
{
}
