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

/**
 * a CSRF token
 *
 * @author Gregor Kofler
 * @version 0.2.2 2026-12-09
 *
 */
class CsrfToken implements \Stringable
{
    /**
     * constructor
     *
     * @param string $id
     * @param string $value
     */
    public function __construct(
        /**
         * allows identification of token
         */
        private readonly string $id,
        /**
         * the random value of the token
         */
        private readonly string $value
    )
    {
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * get id of the CSRF token
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * get value of the CSRF token
     *
     * @return string
     */
    public function getValue(): string
    {
        return $this->value;
    }
}