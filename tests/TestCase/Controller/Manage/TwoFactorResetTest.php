<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

use Crowd\Model\Entity\LogEntry;
use Crowd\TwoFactor\Totp;
use Crowd\TwoFactor\TwoFactor;

/**
 * Admins switch off a user's second factor (phone and codes lost).
 */
class TwoFactorResetTest extends ManageTestCase
{
    public function setUp(): void
    {
        $this->fixtures[] = 'plugin.Crowd.TrustedDevices';
        parent::setUp();
    }

    public function testShownAndReset(): void
    {
        $ann = $this->user('ann@example.com');
        (new TwoFactor())->enable($ann, Totp::newSecret());
        $this->signIn($this->admin);

        $this->get('/admin/crowd/users/edit/' . $ann->id);
        $this->assertResponseOk();
        $this->assertResponseContains('/admin/crowd/users/reset-two-factor/' . $ann->id);

        $this->post('/admin/crowd/users/reset-two-factor/' . $ann->id);
        $this->assertRedirect('/admin/crowd/users/edit/' . $ann->id);
        $this->assertFalse($this->reload($ann)->hasTwoFactor());
        $this->assertContains(LogEntry::TWO_FACTOR_RESET . ':ann@example.com', $this->events());
    }

    public function testNotForOwnAccount(): void
    {
        (new TwoFactor())->enable($this->admin, Totp::newSecret());
        $this->signIn($this->admin);

        $this->get('/admin/crowd/users/edit/' . $this->admin->id);
        $this->assertResponseNotContains('reset-two-factor');
    }

    public function testOnlyWithThePermission(): void
    {
        $ann = $this->user('ann@example.com');
        (new TwoFactor())->enable($ann, Totp::newSecret());
        $editor = $this->user('ed@example.com', [$this->editor]);
        $this->signIn($editor);

        $this->post('/admin/crowd/users/reset-two-factor/' . $ann->id);
        $this->assertTrue($this->reload($ann)->hasTwoFactor());
    }
}
