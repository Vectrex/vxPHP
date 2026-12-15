<?php
/**
 * This file is part of the vxPHP/vxWeb framework
 *
 * (c) Gregor Kofler <info@gregorkofler.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace vxPHP\Http\Exception;

/**
 * @author Gregor Kofler
 *
 * @version 0.1.4 2026-12-09
 */
class HttpException extends \RuntimeException
{
    /**
     * create an exception enriched with additional HTTP status information
     * this allows handling of HTTP errors with a custom exception handler
     *
     * @param int $httpStatusCode
     * @param string $message
     * @param array $headers
     * @param integer $code
     * @param \Exception|null $previous
     */
	public function __construct(private readonly int $httpStatusCode, string $message = '', private readonly array $headers = [], int $code = 0, ?\Exception $previous = null)
    {
		parent::__construct($message, $code, $previous);
	}

	/**
	 * get HTTP status code
	 * 
	 * @return integer
	 */
	public function getStatusCode(): int
    {
		return $this->httpStatusCode;
	}
	
	/**
	 * get headers of exception
	 * 
	 * @return array
	 */
	public function getHeaders(): array
    {
		return $this->headers;
	}
}