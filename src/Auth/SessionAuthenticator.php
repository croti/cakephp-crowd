<?php
declare(strict_types=1);

namespace Crowd\Auth;

use ArrayAccess;
use Authentication\Authenticator\PrimaryKeySessionAuthenticator;
use Authentication\Authenticator\Result;
use Authentication\Authenticator\ResultInterface;
use Cake\Http\Session;
use Cake\Utility\Security;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The session holds the user id, like `Authentication.PrimaryKeySession`,
 * and a stamp of the password hash. A new password (changed, reset, set in
 * the management pages) ends the sessions on all other devices; the session
 * that changed it gets the new stamp.
 */
class SessionAuthenticator extends PrimaryKeySessionAuthenticator
{
    /**
     * Session keys of the stamp, and of the impersonator's stamp while
     * signed in as someone else.
     */
    public const STAMP_KEY = 'Crowd.SessionStamp';

    public const IMPERSONATOR_STAMP_KEY = 'Crowd.SessionStampImpersonator';

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Authentication\Authenticator\ResultInterface
     */
    public function authenticate(ServerRequestInterface $request): ResultInterface
    {
        $result = parent::authenticate($request);
        $user = $result->getData();
        if (!$result->isValid() || !$user instanceof ArrayAccess) {
            return $result;
        }
        /** @var \Cake\Http\Session $session */
        $session = $request->getAttribute('session');
        $stamp = $session->read(self::STAMP_KEY);
        $current = static::stamp($user);
        if (!is_string($stamp)) {
            // A session from before the stamp: it gets one now.
            $session->write(self::STAMP_KEY, $current);

            return $result;
        }
        if (!hash_equals($stamp, $current)) {
            $session->delete((string)$this->getConfig('sessionKey'));
            $session->delete((string)$this->getConfig('impersonateSessionKey'));
            $session->delete(self::STAMP_KEY);
            $session->delete(self::IMPERSONATOR_STAMP_KEY);
            $session->renew();

            return new Result(null, Result::FAILURE_CREDENTIALS_INVALID, ['The password has changed.']);
        }

        return $result;
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Message\ResponseInterface $response Response
     * @param mixed $identity Identity: entity or array
     * @return array{request: \Psr\Http\Message\ServerRequestInterface, response: \Psr\Http\Message\ResponseInterface}
     */
    public function persistIdentity(
        ServerRequestInterface $request,
        ResponseInterface $response,
        mixed $identity,
    ): array {
        // Only a new sign-in gets a stamp here: the middleware persists again
        // after each page, with the user as loaded before the page changed
        // anything. A page that sets a new password calls restamp().
        $session = $this->session($request);
        $fresh = !$session->check((string)$this->getConfig('sessionKey')) || !$session->check(self::STAMP_KEY);
        $result = parent::persistIdentity($request, $response, $identity);
        if ($fresh && (is_array($identity) || $identity instanceof ArrayAccess)) {
            $session->write(self::STAMP_KEY, static::stamp($identity));
        }

        return $result;
    }

    /**
     * After a new password of the signed-in user: this session goes on.
     *
     * @param \Cake\Http\Session $session Session
     * @param \ArrayAccess<string, mixed>|array<string, mixed> $user User with the new password hash
     * @return void
     */
    public static function restamp(Session $session, ArrayAccess|array $user): void
    {
        $session->write(self::STAMP_KEY, static::stamp($user));
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Message\ResponseInterface $response Response
     * @return array{request: \Psr\Http\Message\ServerRequestInterface, response: \Psr\Http\Message\ResponseInterface}
     */
    public function clearIdentity(ServerRequestInterface $request, ResponseInterface $response): array
    {
        $session = $this->session($request);
        $session->delete(self::STAMP_KEY);
        $session->delete(self::IMPERSONATOR_STAMP_KEY);

        return parent::clearIdentity($request, $response);
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Message\ResponseInterface $response Response
     * @param \ArrayAccess<string, mixed> $impersonator Impersonator
     * @param \ArrayAccess<string, mixed> $impersonated Impersonated
     * @return array{request: \Psr\Http\Message\ServerRequestInterface, response: \Psr\Http\Message\ResponseInterface}
     */
    public function impersonate(
        ServerRequestInterface $request,
        ResponseInterface $response,
        ArrayAccess $impersonator,
        ArrayAccess $impersonated,
    ): array {
        $result = parent::impersonate($request, $response, $impersonator, $impersonated);
        $session = $this->session($request);
        $session->write(self::IMPERSONATOR_STAMP_KEY, $session->read(self::STAMP_KEY));
        $session->write(self::STAMP_KEY, static::stamp($impersonated));

        return $result;
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Message\ResponseInterface $response Response
     * @return array{request: \Psr\Http\Message\ServerRequestInterface, response: \Psr\Http\Message\ResponseInterface}
     */
    public function stopImpersonating(ServerRequestInterface $request, ResponseInterface $response): array
    {
        $session = $this->session($request);
        if ($session->check((string)$this->getConfig('impersonateSessionKey'))) {
            $stamp = $session->read(self::IMPERSONATOR_STAMP_KEY);
            $session->delete(self::IMPERSONATOR_STAMP_KEY);
            if (is_string($stamp)) {
                $session->write(self::STAMP_KEY, $stamp);
            } else {
                $session->delete(self::STAMP_KEY);
            }
        }

        return parent::stopImpersonating($request, $response);
    }

    /**
     * Stamp of a user's password hash; changes with every new password.
     *
     * @param \ArrayAccess<string, mixed>|array<string, mixed> $identity User
     * @return string
     */
    public static function stamp(ArrayAccess|array $identity): string
    {
        $hash = $identity['password'] ?? '';

        return hash_hmac('sha256', is_string($hash) ? $hash : '', Security::getSalt() . '|crowd-session');
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Cake\Http\Session
     */
    protected function session(ServerRequestInterface $request): Session
    {
        /** @var \Cake\Http\Session $session */
        $session = $request->getAttribute('session');

        return $session;
    }
}
