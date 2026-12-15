<?php
/**
 * This file is part of the vxPHP/vxWeb framework
 *
 * (c) Gregor Kofler <info@gregorkofler.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */


namespace vxPHP\Security\Csrf;

use vxPHP\Session\SessionDataBag;
use vxPHP\Security\Csrf\Exception\CsrfTokenException;

/**
 * session storage for CSRF tokens
 *
 * @author Gregor Kofler
 * @version 0.2.3 2026-12-09
 *
 */
class CsrfTokenSessionStorage
{
    /**
     * The namespace used to store values in the session.
     *
     * @var string
     */
    public const string SESSION_NAMESPACE = '_csrf';

    /**
     * constructor
     * retrieve session data (and if needed to initialize session along the way)
     * and the namespace under which the token is stored
     *
     * @param SessionDataBag $sessionDataBag
     * @param string $namespace
     */
    public function __construct(
        /**
         * the session data bag which is used to store the token
         */
        private readonly SessionDataBag $sessionDataBag,
        private readonly string $namespace = self::SESSION_NAMESPACE
    )
    {
    }

    /**
     * retrieves token stored in session under namespaced token id
     *
     * @param string $tokenId
     * @return CsrfToken
     *
     * @throws CsrfTokenException
     */
    public function getToken(string $tokenId): CsrfToken
    {
        $sessionToken = $this->sessionDataBag->get($this->namespace . '/' . $tokenId);

        if (!$sessionToken) {
            throw new CsrfTokenException(sprintf("CSRF token with id '%s' not found.", $tokenId));
        }

        return $sessionToken;
    }

    /**
     * store token under namespaced token id in session
     *
     * @param string $tokenId
     * @param CsrfToken $token
     *
     * @throws \InvalidArgumentException
     */
    public function setToken(string $tokenId, CsrfToken $token): void
    {
        if (!trim($tokenId)) {
            throw new \InvalidArgumentException('Invalid token id.');
        }

        $this->sessionDataBag->set(
            $this->namespace . '/' . $tokenId,
            $token
        );
    }

    /**
     * remove a token previously stored under a namespaced token id in session
     *
     * @param string $tokenId
     * @return CsrfToken|null
     */
    public function removeToken(string $tokenId): ?CsrfToken
    {
        return $this->sessionDataBag->remove($this->namespace . '/' . $tokenId);
    }

    /**
     * check whether a token is stored under a namespaced token id in session
     *
     * @param string $tokenId
     * @return bool
     */
    public function hasToken(string $tokenId): bool
    {
        return $this->sessionDataBag->has($this->namespace . '/' . $tokenId);
    }
}