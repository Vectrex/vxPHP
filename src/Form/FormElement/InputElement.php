<?php
/**
 * This file is part of the vxPHP/vxWeb framework
 *
 * (c) Gregor Kofler <info@gregorkofler.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */


namespace vxPHP\Form\FormElement;

use vxPHP\Application\Exception\ApplicationException;
use vxPHP\Template\Exception\SimpleTemplateException;

/**
 * generic input element
 *
 * @version 0.11.4 2026-12-09
 * @author Gregor Kofler
 */
class InputElement extends FormElement
{
    /**
     * return type of element
     *
     * @return string
     */
    public function getType(): string
    {
        $this->attributes['type'] ??= 'text';
        return $this->attributes['type'];
    }

    /**
     * sets type of input element
     * no validation of correct types is done ATM
     *
     * @param string $type
     * @return InputElement
     */
    public function setType(string $type): InputElement
    {
        if (empty($type)) {
            $type = 'text';
        }

        $this->attributes['type'] = $type;

        return $this;
    }

    /**
     * @param bool $force
     * @return string
     * @throws ApplicationException
     * @throws SimpleTemplateException
     * @see FormElement::render
     */
    public function render(bool $force = false): string
    {
        if (empty($this->html) || $force) {

            if ($this->template) {
                parent::render();
            } else {
                $this->attributes['type'] ??= 'text';

                $attr = [];

                foreach ($this->attributes as $k => $v) {
                    $attr[] = sprintf('%s="%s"', $k, $v);
                }


                $this->html = sprintf('<input name="%s" value="%s" %s>',
                    $this->getName(),
                    htmlspecialchars($this->getModifiedValue()),
                    implode(' ', $attr)
                );
            }
        }

        return $this->html;
    }
}
