<?php
/**
 * emo Plugin Tests
 *
 * @package emo
 * @subpackage test
 */

use TreehillStudio\Emo\Plugins\Events\OnLoadWebDocument;
use TreehillStudio\Emo\Plugins\Events\OnWebPagePrerender;

class emoPluginTest extends emoTestCase
{
    /** @var array The modx properties that are restored after each test */
    private $backup = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->backup = [
            'config' => $this->modx->config,
            'resource' => $this->modx->resource,
            'jscripts' => $this->modx->jscripts,
            'sjscripts' => $this->modx->sjscripts,
            'loadedjscripts' => $this->modx->loadedjscripts,
        ];

        // The test case resets the placeholders, but the [[++setting]] tags (e.g. in the static file path of the chunk) need them
        $this->modx->setPlaceholders($this->modx->config, '+');

        // The default values of the system settings
        $this->setSettings([
            'tpl_only' => '1',
            'selection_type' => 'exclude',
            'selection_range' => '',
            'include_scripts' => '1',
            'js_path' => '',
            'css_path' => '',
            'no_script_message' => '',
            'adresses_tpl' => 'tplEmoAdresses',
            'debug' => '0',
        ]);
        // The test case enables the debug option, that has precedence over the system setting
        unset($this->emo->options['debug']);
        $this->emo->options['adresses_tpl'] = 'tplEmoAdresses';

        $this->modx->jscripts = [];
        $this->modx->sjscripts = [];
        $this->modx->loadedjscripts = [];
    }

    public function tearDown(): void
    {
        $this->modx->config = $this->backup['config'];
        $this->modx->resource = $this->backup['resource'];
        $this->modx->jscripts = $this->backup['jscripts'];
        $this->modx->sjscripts = $this->backup['sjscripts'];
        $this->modx->loadedjscripts = $this->backup['loadedjscripts'];

        parent::tearDown();
    }

    /**
     * Set system settings of the extra.
     *
     * @param array $settings
     */
    private function setSettings(array $settings): void
    {
        foreach ($settings as $key => $value) {
            $this->modx->config['emo.' . $key] = $value;
        }
    }

    /**
     * Create the current resource with an output.
     *
     * @param int $id
     * @param int $template
     * @param string $output
     * @return modResource
     */
    private function setResource(int $id, int $template = 1, string $output = ''): modResource
    {
        /** @var modResource $resource */
        $resource = $this->modx->newObject('modResource');
        $resource->set('id', $id);
        $resource->set('template', $template);
        $resource->_output = $output;
        $this->modx->resource = $resource;
        return $resource;
    }

    /**
     * Run the plugin event class.
     *
     * @param string $class
     * @return mixed
     */
    private function runPlugin(string $class)
    {
        $scriptProperties = [];
        $plugin = new $class($this->modx, $scriptProperties);
        $plugin->run();
        return $plugin;
    }

    public function testInitDefaultSettingsRunThePlugin()
    {
        $this->setResource(5);
        $scriptProperties = [];
        $plugin = new OnWebPagePrerender($this->modx, $scriptProperties);

        $this->assertTrue($plugin->init());
    }

    public function testInitExcludeSelection()
    {
        $this->setSettings(['selection_type' => 'exclude', 'selection_range' => '3, 5']);
        $scriptProperties = [];
        $plugin = new OnWebPagePrerender($this->modx, $scriptProperties);

        $this->setResource(5);
        $this->assertFalse($plugin->init(), 'A listed resource is excluded.');
        $this->setResource(3);
        $this->assertFalse($plugin->init(), 'The ids in the range are trimmed.');
        $this->setResource(4);
        $this->assertTrue($plugin->init(), 'An unlisted resource is not excluded.');
    }

    public function testInitIncludeSelection()
    {
        $this->setSettings(['selection_type' => 'include', 'selection_range' => '3, 5']);
        $scriptProperties = [];
        $plugin = new OnWebPagePrerender($this->modx, $scriptProperties);

        $this->setResource(5);
        $this->assertTrue($plugin->init(), 'A listed resource is included.');
        $this->setResource(4);
        $this->assertFalse($plugin->init(), 'An unlisted resource is not included.');
    }

    public function testInitIncludeSelectionWithEmptyRange()
    {
        $this->setSettings(['selection_type' => 'include', 'selection_range' => '']);
        $scriptProperties = [];
        $plugin = new OnWebPagePrerender($this->modx, $scriptProperties);

        $this->setResource(5);
        $this->assertFalse($plugin->init());
    }

    public function testInitTemplateOnly()
    {
        $this->setResource(5, 0);
        $scriptProperties = [];
        $plugin = new OnWebPagePrerender($this->modx, $scriptProperties);

        $this->setSettings(['tpl_only' => '1']);
        $this->assertFalse($plugin->init(), 'A resource without a template is skipped.');
        $this->setSettings(['tpl_only' => '0']);
        $this->assertTrue($plugin->init(), 'A resource without a template is processed.');
    }

    public function testPrerenderObfuscatesAndInjectsScriptBeforeBodyEnd()
    {
        if ($this->modx->getChunk($this->emo->options['adresses_tpl'], ['addr_array' => '[]']) === '') {
            $this->markTestSkipped('The chunk ' . $this->emo->options['adresses_tpl'] . ' is not installed or can not be rendered in this MODX test environment.');
        }
        $resource = $this->setResource(5, 1, '<html><body><p>a@example.com</p></body></html>');
        $this->runPlugin(OnWebPagePrerender::class);

        $output = $resource->_output;
        $this->assertStringNotContainsString('a@example.com', $output);
        $this->assertSame(1, substr_count($output, 'emo_addresses'));
        $this->assertLessThan(strpos($output, '</body>'), strpos($output, 'var emo_addresses'));
        // The key and the encrypted link
        $addresses = $this->modx->getPlaceholder('emo_addresses');
        $this->assertIsArray($addresses);
        $this->assertCount(2, $addresses);
        $this->assertStringContainsString(json_encode($addresses), $output);
    }

    public function testPrerenderWithoutAddressesLeavesOutputUntouched()
    {
        $source = '<html><body><p>No address</p></body></html>';
        $resource = $this->setResource(5, 1, $source);
        $this->runPlugin(OnWebPagePrerender::class);

        $this->assertSame($source, $resource->_output);
        $this->assertNull($this->modx->getPlaceholder('emo_addresses'));
    }

    public function testPrerenderSkippedResourceIsNotChanged()
    {
        $this->setSettings(['selection_type' => 'exclude', 'selection_range' => '5']);
        $source = '<html><body><p>a@example.com</p></body></html>';
        $resource = $this->setResource(5, 1, $source);
        $this->runPlugin(OnWebPagePrerender::class);

        $this->assertSame($source, $resource->_output);
    }

    public function testPrerenderUsesTheNoScriptMessageSetting()
    {
        $this->setSettings(['no_script_message' => 'Please enable JS']);
        $resource = $this->setResource(5, 1, '<html><body><p>a@example.com</p></body></html>');
        $this->runPlugin(OnWebPagePrerender::class);

        $this->assertStringContainsString('<span class="emo_address">Please enable JS</span>', $resource->_output);
    }

    public function testPrerenderFallsBackToTheLexiconMessage()
    {
        $this->setSettings(['no_script_message' => '']);
        $resource = $this->setResource(5, 1, '<html><body><p>a@example.com</p></body></html>');
        $this->runPlugin(OnWebPagePrerender::class);

        $message = $this->modx->lexicon('emo.no_script_message');
        $this->assertNotSame('emo.no_script_message', $message, 'The lexicon entry exists.');
        $this->assertStringContainsString('<span class="emo_address">' . $message . '</span>', $resource->_output);
    }

    public function testPrerenderLinksTheNoScriptResource()
    {
        /** @var modResource $target */
        $target = $this->modx->getObject('modResource', ['deleted' => false, 'published' => true]);
        if (!$target) {
            $this->markTestSkipped('The MODX installation has no published resource.');
        }
        $this->setSettings(['no_script_message' => (string)$target->get('id')]);
        $resource = $this->setResource(5, 1, '<html><body><p>a@example.com</p></body></html>');
        $this->runPlugin(OnWebPagePrerender::class);

        $link = '<a href="' . $this->modx->makeUrl($target->get('id'), '', '', 'abs') . '">' . $target->get('pagetitle') . '</a>';
        $this->assertStringContainsString('<span class="emo_address">' . $link . '</span>', $resource->_output);
    }

    public function testPrerenderKeepsANumericMessageWithoutAResource()
    {
        $this->setSettings(['no_script_message' => '99999999']);
        $resource = $this->setResource(5, 1, '<html><body><p>a@example.com</p></body></html>');
        $this->runPlugin(OnWebPagePrerender::class);

        $this->assertStringContainsString('<span class="emo_address">99999999</span>', $resource->_output);
    }

    public function testLoadWebDocumentRegistersTheDefaultScript()
    {
        $this->setResource(5);
        $this->runPlugin(OnLoadWebDocument::class);

        $expected = $this->emo->getOption('assetsUrl') . 'js/emo.min.js?v=' . $this->emo->version;
        $this->assertArrayHasKey($expected, $this->modx->loadedjscripts);
        $this->assertEmpty($this->modx->sjscripts);
    }

    public function testLoadWebDocumentDoesNotRegisterScriptsIfDisabled()
    {
        $this->setSettings(['include_scripts' => '0']);
        $this->setResource(5);
        $this->runPlugin(OnLoadWebDocument::class);

        $this->assertEmpty($this->modx->loadedjscripts);
    }

    public function testLoadWebDocumentUsesACustomScriptPath()
    {
        $this->setSettings(['js_path' => '/custom/emo.js']);
        $this->setResource(5);
        $this->runPlugin(OnLoadWebDocument::class);

        $this->assertArrayHasKey('/custom/emo.js?v=' . $this->emo->version, $this->modx->loadedjscripts);
    }

    public function testLoadWebDocumentRegistersTheStylesheet()
    {
        $this->setSettings(['css_path' => '/custom/emo.css']);
        $this->setResource(5);
        $this->runPlugin(OnLoadWebDocument::class);

        $this->assertStringContainsString('/custom/emo.css', implode("\n", $this->modx->sjscripts));
    }

    public function testLoadWebDocumentSkipsExcludedResources()
    {
        $this->setSettings(['selection_type' => 'exclude', 'selection_range' => '5']);
        $this->setResource(5);
        $this->runPlugin(OnLoadWebDocument::class);

        $this->assertEmpty($this->modx->loadedjscripts);
    }

    public function testPrerenderInsertsTheScriptLiterallyBeforeTheLastBodyEnd()
    {
        // The debug output contains the replacement references $1 and \1
        $this->setSettings(['debug' => '1']);
        $link = '<a href="mailto:a@example.com">Cost $1 \\1 ${1}</a>';
        $resource = $this->setResource(5, 1, '<html><body>' . $link . '<script>var s = "</body>";</script></body></html>');
        $this->runPlugin(OnWebPagePrerender::class);

        $output = $resource->_output;
        $this->assertStringContainsString('Cost $1 \\1 ${1}', $output);
        $this->assertSame(1, substr_count($output, '<!-- Emo debugging'));
        $this->assertSame(strlen($output) - strlen('</body></html>'), strpos($output, '</body></html>'));
        $this->assertLessThan(strrpos($output, '</body>'), strpos($output, '<!-- Emo debugging'));
        $this->assertGreaterThan(strpos($output, 'var s = "</body>"'), strpos($output, '<!-- Emo debugging'));
    }
}
