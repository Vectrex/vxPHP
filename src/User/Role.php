<?php
/**
 * This file is part of the vxPHP/vxWeb framework
 *
 * (c) Gregor Kofler <info@gregorkofler.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace vxPHP\User;

/**
 * Represents a role assigned to a user
 * 
 * @author Gregor Kofler, info@gregorkofler.com
 * @version 0.1.1 2026-12-09
 */
class Role implements \Stringable
{
	/**
	 * name of the role
	 *
	 * @var string
	 */
	protected string $roleName;

	public function __construct(string $role)
    {
		$this->roleName = strtolower($role);
	}

	/**
	 * get name of role
	 * 
	 * @return string
	 */
	public function getRoleName(): string
    {
		return $this->roleName;
	}
	
	/**
	 * return name of role
	 * 
	 * @return string
	 */
	public function __toString(): string
    {
		return $this->roleName;
	}
}