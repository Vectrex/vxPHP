<?php
/**
 * This file is part of the vxPHP/vxWeb framework
 *
 * (c) Gregor Kofler <info@gregorkofler.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace vxPHP\Template;

use vxPHP\Application\Exception\ApplicationException;
use vxPHP\Template\Exception\SimpleTemplateException;
use vxPHP\Application\Application;
use vxPHP\Template\Filter\SimpleTemplateFilterInterface;
use vxPHP\Template\Filter\ImageCache;
use vxPHP\Template\Filter\AnchorHref;
use vxPHP\Template\Filter\LocalizedPhrases;
use vxPHP\Template\Filter\Spaceless;

/**
 * A simple templating system
 *
 * @author Gregor Kofler
 * @version 2.5.3 2026-12-09
 */

class SimpleTemplate
{
    /**
     * template buffers which hold a part of the template each
     *
     * @var TemplateBuffer
     */
    private readonly TemplateBuffer $bufferInstance;

    /**
     * the raw string of the template contents
     * will split into one or more template buffer instances
     *
     * @var string
     */
    private string $rawContents;

    /**
     * an associative array of blocks
     * contains the result of parsing the <!-- { extend:<parent-template-file>@<block-name> } --> comments
     * with <block-name> as key and the file content between such comments (or the end of file) as values
     *
     * @var array|null
     */
    private ?array $blocks = null;

    /**
     * array with slot names provided by a template
     * contains the result of parsing <!-- { block:<block-name> } --> comments
     */
    private ?array $slots = null;

    /**
     * @var string|null
     *
     * the processed template string
     */
    private ?string $contents = null;

    /**
     * store for added custom filters with addFilter()
     *
     * @var SimpleTemplateFilterInterface []
     */
    private array $filters = [];

    /**
     * keeps instances of pre-configured filters
     * will be applied before any added custom filters
     *
     * @var SimpleTemplateFilterInterface []
     */
    private readonly array $defaultFilters;

    /**
     * ids of blocked filters
     * allow turning of configured filters temporarily
     *
     * @var array
     */
    private array $blockedFilters = [];

    /**
     * name of a parent template found in <!-- extend: ... -->
     *
     * @var string|null
     */
    private ?string $parentTemplateFilename = null;

    /**
     * the regular expression used to search for an "extend@..." directive
     *
     * @var string
     */
    protected const string EXTEND_REX = '~<!--\s*{\s*extend:\s*([\w./-]+)\s*@\s*([\w-]+)\s*}\s*-->~';

    /**
     * the regular expression to extract block/slot names from a template
     */
    protected const string BLOCK_REX = '~<!--\s*{\s*block\s*:\s*(.*?)\s*}\s*-->~';

    /**
     * the regular expression format to search for given "block" directives
     */
    protected const string BLOCK_REX_FORMAT = '~<!--\s*{\s*block\s*:\s*%s\s*}\s*-->~';


    /**
     * initialize a template based on $file
     * if $file is omitted, the content can be set with setRawContents() later
     *
     * @param string|null $file
     * @throws ApplicationException
     * @throws SimpleTemplateException
     */
    public function __construct(?string $file = null)
    {
        $this->bufferInstance = new TemplateBuffer();

        $this->defaultFilters = [
            strtolower(AnchorHref::class) => new AnchorHref(),
            strtolower(ImageCache::class) => new ImageCache(),
            strtolower(LocalizedPhrases::class) => new LocalizedPhrases(),
            strtolower(Spaceless::class) => new Spaceless()
            // new AssetsPath()
        ];

        if ($file) {
            if (file_exists($file)) {
                $this->setRawContents(file_get_contents($file));
            } else {
                $application = Application::getInstance();
                $path = $application->getRootPath() . (defined('TPL_PATH') ? str_replace('/', DIRECTORY_SEPARATOR, ltrim(TPL_PATH, '/')) : '');

                if (!file_exists($path . $file)) {
                    throw new SimpleTemplateException(sprintf("Template file '%s' does not exist.", $path . $file), SimpleTemplateException::TEMPLATE_FILE_DOES_NOT_EXIST);
                }

                $this->setRawContents(file_get_contents($path . $file));
            }
        }
    }

    /**
     * static method to allow method chaining
     *
     * @param string|null $file
     * @return SimpleTemplate
     * @throws ApplicationException
     * @throws SimpleTemplateException
     */
    public static function create(?string $file = null): self
    {
        return new static($file);
    }

    /**
     * set or overwrite the raw contents of the template
     *
     * @param string $contents
     * @return SimpleTemplate
     * @throws SimpleTemplateException
     */
    public function setRawContents(string $contents): self
    {
        $this->rawContents = $contents;
        $this->parseTemplate();
        return $this;
    }

    /**
     * check whether the template file contains PHP code
     * does this by searching for opening PHP tags:
     * <? <?= <?php
     * no checks for ASP notation are applied
     *
     * @return boolean
     */
    public function containsPHP(): bool
    {
        return 1 === preg_match('~<\?(?:=|php\s|\s)~', $this->rawContents);
    }

    /**
     * return the plain file content of the template file
     *
     * @return string
     */
    public function getRawContents(): string
    {
        return $this->rawContents;
    }

    /**
     * return an associative array of template blocks
     * the key indicates the block name, the value the actual content
     *
     * @return array|null
     */
    public function getBlocks(): ?array
    {
        return $this->blocks;
    }

    /**
     * return an array of slot names found in the template
     *
     * @return array|null
     */
    public function getSlots(): ?array
    {
        return $this->slots;
    }

    /**
     * get the filename of the parent template
     *
     * @return string|null
     */
    public function getParentTemplateFilename(): ?string
    {
        return $this->parentTemplateFilename;
    }

    /**
     * explicitly insert the template at the $ blockName position
     *
     * @param SimpleTemplate $childTemplate
     * @param string $blockName
     * @return SimpleTemplate
     * @throws SimpleTemplateException
     */
    public function insertTemplateAt(self $childTemplate, string $blockName): self
    {
        $blockRegExp = sprintf(self::BLOCK_REX_FORMAT, $blockName);

        if (preg_match($blockRegExp, $this->rawContents)) {
            $this->setRawContents(preg_replace($blockRegExp, $childTemplate->getRawContents(), $this->rawContents));
        } else {
            throw new SimpleTemplateException(sprintf("Could not insert child template at '%s'.", $blockName), SimpleTemplateException::TEMPLATE_INVALID_NESTING);
        }

        return $this;
    }

    /**
     * assign value to a variable, which is then available within the template
     *
     * @param array|string $var
     * @param mixed|null $value
     * @return SimpleTemplate
     * @throws SimpleTemplateException
     */
    public function assign(array|string $var, mixed $value = null): self
    {
        if (is_array($var)) {
            foreach ($var as $k => $v) {
                if (false === preg_match('/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/', $k)) {
                    throw new SimpleTemplateException("Invalid property name '%s'", $k);
                }

                if (in_array($k, TemplateBuffer::INVALID_PROPERTIES, true)) {
                    throw new SimpleTemplateException("Tried to assign invalid property '%s'", $k);
                }
                $this->bufferInstance->$k = $v;
            }

            return $this;
        }

        if (false === preg_match('/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/', $var)) {
            throw new SimpleTemplateException("Invalid property name '%s'", $var);
        }
        if (in_array($var, TemplateBuffer::INVALID_PROPERTIES, true)) {
            throw new SimpleTemplateException("Tried to assign invalid property '%s'", $var);
        }

        $this->bufferInstance->$var = $value;

        return $this;
    }

    /**
     * works as SimpleTemplate::assign() but will escape the value
     * before assigning it; will only handle values that can
     * be converted to strings
     *
     * @param array|string $var
     * @param mixed|null $value
     * @return $this
     * @throws SimpleTemplateException
     */
    public function assignString(array|string $var, mixed $value = null): self
    {
        if (is_array($var)) {
            foreach ($var as $k => $v) {
                if (false === preg_match('/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/', $k)) {
                    throw new SimpleTemplateException("Invalid property name '%s'", $k);
                }
                if (in_array($k, TemplateBuffer::INVALID_PROPERTIES, true)) {
                    throw new SimpleTemplateException("Tried to assign invalid property '%s'", $k);
                }
                if (is_scalar($v)) {
                    $this->bufferInstance->$k = htmlspecialchars((string)$v);
                } else if (is_object($v) && method_exists($v, '__toString')) {
                    $this->bufferInstance->$k = htmlspecialchars($v->__toString());
                } else {
                    throw new SimpleTemplateException(sprintf("String value can not be evaluated for property '%s'", $k));
                }
            }
            return $this;
        }

        if (false === preg_match('/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/', $var)) {
            throw new SimpleTemplateException("Invalid property name '%s'", $var);
        }
        if (in_array($var, TemplateBuffer::INVALID_PROPERTIES, true)) {
            throw new SimpleTemplateException("Tried to assign invalid property '%s'", $var);
        }
        if (is_scalar($value)) {
            $this->bufferInstance->$var = htmlspecialchars((string)$value);
        } else if (is_object($value) && method_exists($value, '__toString')) {
            $this->bufferInstance->$var = htmlspecialchars($value->__toString());
        } else {
            throw new SimpleTemplateException(sprintf("String value can not be evaluated for property '%s'.", $var));
        }

        return $this;
    }

    /**
     * appends filter to filter queue
     *
     * @param SimpleTemplateFilterInterface $filter
     * @return SimpleTemplate
     * @throws SimpleTemplateException
     */
    public function addFilter(SimpleTemplateFilterInterface $filter): self
    {
        if (array_key_exists(strtolower($filter::class), $this->defaultFilters)) {
            throw new SimpleTemplateException(sprintf("Filter class '%s' is already configured as default filter.", $filter::class));
        }

        $this->filters[strtolower($filter::class)] = $filter;
        return $this;
    }

    /**
     * block a pre-configured filter
     *
     * @param string $filterId
     * @return $this
     */
    public function blockFilter(string $filterId): self
    {
        if (!in_array($filterId, $this->blockedFilters, true)) {
            $this->blockedFilters[] = $filterId;
        }

        return $this;
    }

    /**
     * output parsed template
     *
     * if an array of filters is passed, it will replace any previously
     * configured or added filters including the default filters
     *
     * @param SimpleTemplateFilterInterface [] $filters
     * @return string
     * @throws SimpleTemplateException
     * @throws ApplicationException
     */
    public function display(?array $filters = null): string
    {
        $this->extend();
        $this->fillBuffer();

        if (null !== $filters) {

            // won't check for duplicate filters

            foreach ($filters as $filter) {
                if (!$filter instanceof SimpleTemplateFilterInterface) {
                    throw new SimpleTemplateException('Tried to apply a filter which does not implement the SimpleTemplateFilterInterface.');
                }
            }

            $this->applyFilters($filters);
            $this->removeEmptyBlocks();
            return $this->contents;
        }

        // get default filters and added filters

        $filtersToApply = array_merge($this->defaultFilters, $this->filters);

        // add configured filters

        try {
            $templatingConfig = Application::getInstance()->getConfig()->templating;
        } catch (ApplicationException) {
            $templatingConfig = null;
        }

        if ($templatingConfig) {
            foreach ($templatingConfig->filters as $id => $filter) {

                if (!in_array($id, $this->blockedFilters, true)) {

                    // load class file

                    $instance = new $filter['class']();

                    // check whether instance implements FilterInterface

                    if (!$instance instanceof SimpleTemplateFilterInterface) {
                        throw new SimpleTemplateException(sprintf("Template filter '%s' (class %s) does not implement the SimpleTemplateFilterInterface.", $id, $filter::class));
                    }

                    if (array_key_exists(strtolower($instance::class), $filtersToApply)) {
                        throw new SimpleTemplateException("Template filter '%s' (class %s) has been already set.", $id, $filter::class);
                    }

                    $filtersToApply[strtolower($instance::class)] = $instance;
                }
            }
        }

        $this->applyFilters($filtersToApply);
        return $this->contents;
    }

    /**
     * allow extension of a parent template with the current template
     *
     * searches in current rawContents for
     * <!-- { extend: parent_template.php @ content_block } -->
     * and in template to extend for
     * <!-- { block: content_block } -->
     *
     * current raw content is then replaced by parent rawContents with current rawContents filled in
     *
     * @throws SimpleTemplateException
     * @throws ApplicationException
     */
    private function extend(): void
    {
        if ($this->parentTemplateFilename) {
            if (file_exists($this->parentTemplateFilename)) {
                $path = $this->parentTemplateFilename;
            } else {
                $path = Application::getInstance()->getRootPath() . (defined('TPL_PATH') ? str_replace('/', DIRECTORY_SEPARATOR, ltrim(TPL_PATH, '/')) : '') . $this->parentTemplateFilename;

                if (!file_exists($path)) {
                    throw new SimpleTemplateException(sprintf("Parent template file '%s' not assigned.", $path), SimpleTemplateException::TEMPLATE_FILE_DOES_NOT_EXIST);
                }
            }

            $this->contents = file_get_contents($path);

            foreach ($this->blocks as $blockName => $markup) {
                $blockRegExp = '~<!--\s*\{\s*block\s*:\s*' . $blockName . '\s*}\s*-->~';

                if (preg_match($blockRegExp, $this->contents)) {
                    $this->contents = preg_replace($blockRegExp, $markup, $this->contents);
                }
            }
        } else {
            $this->contents = implode('', $this->blocks);
        }
    }

    /**
     * apply filters to the template before output
     *
     * @param SimpleTemplateFilterInterface[] $filters
     */
    private function applyFilters(array $filters): void
    {
        foreach ($filters as $filter) {
            $filter->apply($this->contents);
        }
    }

    /**
     * remove any orphaned <!-- { block: ... } --> comments
     */
    private function removeEmptyBlocks(): void
    {
        $this->contents = preg_replace('~<!--\s*{\s*block\s*:\s*.*?\s*}\s*-->~', '', $this->contents);
    }

    /**
     * fetches the template file and evaluates content
     * immediate output suppressed by output buffering
     */
    private function fillBuffer(): void
    {
        // wrap bufferInstance in closure to allow the use of $this in template

        $this->bufferInstance->__rawContents = $this->contents;

        $closure = function ($outer): void {

            ob_start();

            eval('?>' . $this->__rawContents);
            $outer->contents = ob_get_clean();
        };

        $boundClosure = $closure->bindTo($this->bufferInstance);
        $boundClosure($this);
    }

    /**
     * to extract all slots of the template and
     * all blocks of the template,
     * all blocks must point to the same parent template
     *
     * @throws SimpleTemplateException
     */
    private function parseTemplate(): void
    {
        // retrieve all block names

        preg_match_all(self::BLOCK_REX, $this->rawContents, $matches);
        $this->slots = $matches[1] ?? [];

        // retrieve all blocks, checking for common parent template name

        preg_match_all(self::EXTEND_REX, ltrim($this->rawContents), $matches, PREG_OFFSET_CAPTURE);

        // blocks got identified

        if ($matches[0]) {

            // first extend is preceded by chars

            if ($matches[0][0][1]) {
                throw new SimpleTemplateException('First extend directive preceded by non-whitespace characters.');
            }

            // check for single parent template name

            if (count(array_unique(array_column($matches[1], 0))) !== 1) {
                throw new SimpleTemplateException('No support of multiple parent templates.');
            }

            $this->parentTemplateFilename = $matches[1][0][0];

            $blocks = array_filter(preg_split(self::EXTEND_REX, $this->rawContents), trim(...));

            if (count($matches[2]) !== count($blocks)) {
                throw new SimpleTemplateException('Mismatch of block markers and block contents. Block contents must not be empty.');
            }

            $this->blocks = array_combine(array_column($matches[2], 0), array_map(trim(...), $blocks));
        } // no blocks

        else {
            $this->blocks = [trim($this->rawContents)];
        }
    }
}