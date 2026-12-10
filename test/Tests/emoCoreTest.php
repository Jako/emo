<?php
/**
 * emo Core Tests
 *
 * @package emo
 * @subpackage test
 */

class emoCoreTest extends emoTestCase
{
    public function testObfuscateEmailPage()
    {
        $source = file_get_contents($this->modx->config['testPath'] . 'Data/Page/source.page.tpl');
        $source = $this->emo->obfuscateEmail($source);
        $result = file_get_contents($this->modx->config['testPath'] . 'Data/Page/result.page.tpl');

        $this->assertEquals($source, $result);
    }

    public function testUnicodeEntities()
    {
        $source = file_get_contents($this->modx->config['testPath'] . 'Data/Page/source.unicodeentities.tpl');
        $source = $this->emo->obfuscateEmail($source);
        $result = file_get_contents($this->modx->config['testPath'] . 'Data/Page/result.unicodeentities.tpl');

        $this->assertEquals($source, $result);
    }

    /**
     * Decrypt an entry of the address array with the key in the first entry.
     *
     * @param array $addrArray
     * @param int $index
     * @return string
     */
    private function decryptAddress(array $addrArray, int $index): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
        return base64_decode(strtr($addrArray[$index], $addrArray[0], $alphabet));
    }

    /**
     * Wrap a html fragment in a body, because only the body content is obfuscated.
     *
     * @param string $html
     * @return string
     */
    private function body(string $html): string
    {
        return '<body>' . $html . '</body>';
    }

    public function testMailtoWithQueryAndPlainText()
    {
        $source = '<a href="mailto:a@example.com?subject=Hi">Contact us</a>';
        $output = $this->emo->obfuscateEmail($this->body($source));

        $this->assertStringNotContainsString('@', $output);
        $this->assertStringNotContainsString('mailto', $output);
        $this->assertEquals(
            '<a class="emo_address" href="mailto:a@example.com?subject=Hi">Contact us</a>',
            $this->decryptAddress($this->emo->options['addrArray'], 1)
        );
    }

    public function testMailtoWithEmptyLinkText()
    {
        $source = '<a href="mailto:a@example.com"></a>';
        $this->emo->obfuscateEmail($this->body($source));

        $this->assertEquals(
            '<a class="emo_address" href="mailto:a@example.com">a@example.com</a>',
            $this->decryptAddress($this->emo->options['addrArray'], 1)
        );
    }

    public function testDuplicateLinkReusesCiphertext()
    {
        $link = '<a href="mailto:a@example.com">Mail</a>';
        $output = $this->emo->obfuscateEmail($this->body($link . ' ' . $link . ' <a href="mailto:b@example.com">Other</a>'));
        $addrArray = $this->emo->options['addrArray'];

        // The key and one entry for each of the three placeholders
        $this->assertCount(4, $addrArray);
        $this->assertSame($addrArray[1], $addrArray[2]);
        $this->assertNotSame($addrArray[1], $addrArray[3]);
        $this->assertStringContainsString('id="_emoaddrId1"', $output);
        $this->assertStringContainsString('id="_emoaddrId2"', $output);
        $this->assertStringContainsString('id="_emoaddrId3"', $output);
        $this->assertStringContainsString('b@example.com', $this->decryptAddress($addrArray, 3));
    }

    public function testExcludedPartsAreNotObfuscated()
    {
        $source = '<form action="/"><input value="form@example.com"></form>' .
            '<!-- emo-exclude --><p>excluded@example.com</p><!-- /emo-exclude -->' .
            '<p>obfuscated@example.com</p>';
        $output = $this->emo->obfuscateEmail($this->body($source));

        $this->assertStringContainsString('form@example.com', $output);
        $this->assertStringContainsString('<p>excluded@example.com</p>', $output);
        $this->assertStringNotContainsString('obfuscated@example.com', $output);
        // The exclude markers are removed
        $this->assertStringNotContainsString('emo-exclude', $output);
        $this->assertCount(2, $this->emo->options['addrArray']);
    }

    public function testNonAddressesAreNotObfuscated()
    {
        $source = $this->body('<p>user@localhost logo@2x.png name@example.invalidtld</p>');
        $output = $this->emo->obfuscateEmail($source);

        $this->assertSame($source, $output);
        $this->assertSame(0, $this->emo->options['addrCount']);
        $this->assertSame([], $this->emo->options['addrArray']);
    }

    public function testExistingLinkClassIsKept()
    {
        $this->emo->obfuscateEmail($this->body('<a class="button" href="mailto:a@example.com">Mail</a>'));

        $this->assertSame(
            '<a class="emo_address button" href="mailto:a@example.com">Mail</a>',
            $this->decryptAddress($this->emo->options['addrArray'], 1)
        );
    }

    public function testStateIsResetBetweenCalls()
    {
        $this->emo->obfuscateEmail($this->body('<p>a@example.com b@example.com</p>'));
        $this->assertSame(3, $this->emo->options['addrCount']);

        $output = $this->emo->obfuscateEmail($this->body('<p>c@example.com</p>'));

        $this->assertSame(2, $this->emo->options['addrCount']);
        $this->assertCount(2, $this->emo->options['addrArray']);
        $this->assertStringContainsString('id="_emoaddrId1"', $output);
        $this->assertStringNotContainsString('id="_emoaddrId2"', $output);
        $this->assertSame('c@example.com', strip_tags($this->decryptAddress($this->emo->options['addrArray'], 1)));
    }

    public function testOnlyTheBodyIsObfuscated()
    {
        $source = '<html><head><title>a@example.com</title><meta name="author" content="head@example.com"></head>' .
            '<BODY class="page"><p>body@example.com</p></BODY></html>';
        $output = $this->emo->obfuscateEmail($source);

        $this->assertStringContainsString('<title>a@example.com</title>', $output);
        $this->assertStringContainsString('content="head@example.com"', $output);
        $this->assertStringContainsString('<BODY class="page"><p><span id="_emoaddrId1">', $output);
        $this->assertStringEndsWith('</p></BODY></html>', $output);
        $this->assertCount(2, $this->emo->options['addrArray']);
    }

    public function testContentAfterTheBodyIsNotObfuscated()
    {
        $source = '<body><p>a@example.com</p></body><!-- after@example.com -->';
        $output = $this->emo->obfuscateEmail($source);

        $this->assertStringContainsString('</body><!-- after@example.com -->', $output);
        $this->assertStringNotContainsString('<p>a@example.com</p>', $output);
    }

    public function testBodyWithoutClosingTagIsNotChanged()
    {
        $source = '<head><title>a@example.com</title></head><body><p>b@example.com</p>';

        $this->assertSame($source, $this->emo->obfuscateEmail($source));
        $this->assertSame(0, $this->emo->options['addrCount']);
    }

    public function testContentWithoutBodyIsNotChanged()
    {
        $source = '<p>a@example.com</p> <a href="mailto:b@example.com">Mail</a>';

        $this->assertSame($source, $this->emo->obfuscateEmail($source));
        $this->assertSame(0, $this->emo->options['addrCount']);
        $this->assertSame([], $this->emo->options['addrArray']);
    }

    public function testScriptAndTextareaAreNotObfuscated()
    {
        $source = '<body><script type="application/ld+json">{"email":"json@example.com"}</script>' .
            '<TEXTAREA name="t">area@example.com</TEXTAREA>' .
            '<script>var a = "x@example.com";</script><p>text@example.com</p></body>';
        $output = $this->emo->obfuscateEmail($source);

        $this->assertStringContainsString('{"email":"json@example.com"}', $output);
        $this->assertStringContainsString('>area@example.com</TEXTAREA>', $output);
        $this->assertStringContainsString('var a = "x@example.com";', $output);
        $this->assertStringNotContainsString('text@example.com', $output);
        $this->assertCount(2, $this->emo->options['addrArray']);
    }

    public function testFormWithScriptIsNotObfuscated()
    {
        $source = '<body><FORM><script>var a = 1;</script><input value="form@example.com"></FORM><p>b@example.com</p></body>';
        $output = $this->emo->obfuscateEmail($source);

        $this->assertStringContainsString('<input value="form@example.com"></FORM>', $output);
        $this->assertStringNotContainsString('b@example.com', $output);
    }

    public function testNonAsciiAddressesAreObfuscated()
    {
        $addresses = ['info@müller.de', 'jörg@example.com', 'почта@пример.рф', 'user@example.рф'];
        foreach ($addresses as $address) {
            $output = $this->emo->obfuscateEmail($this->body('<p>' . $address . '</p>'));

            $this->assertStringNotContainsString($address, $output, $address);
            $this->assertStringContainsString('<p><span id="_emoaddrId1">', $output, $address);
            $this->assertSame(
                '<a class="emo_address" href="mailto:' . $address . '">' . $address . '</a>',
                // The link text is encoded with html entities (&uuml;), that are displayed as the characters
                html_entity_decode($this->decryptAddress($this->emo->options['addrArray'], 1), ENT_NOQUOTES, 'UTF-8'),
                $address
            );
        }
    }

    public function testNonAsciiMailtoLinkIsObfuscated()
    {
        $output = $this->emo->obfuscateEmail($this->body('<a href="mailto:info@müller.de">Kontakt</a>'));

        $this->assertStringNotContainsString('müller', $output);
        $this->assertSame(
            '<a class="emo_address" href="mailto:info@müller.de">Kontakt</a>',
            $this->decryptAddress($this->emo->options['addrArray'], 1)
        );
    }

    public function testNonAsciiNonAddressesAreNotObfuscated()
    {
        $source = $this->body('<p>müller@localhost Straße@Haus.nichtexistent</p>');

        $this->assertSame($source, $this->emo->obfuscateEmail($source));
    }

    /**
     * Run a callback and return the entries that are logged meanwhile.
     *
     * @param callable $callback
     * @return array The logged entries
     */
    private function captureLog(callable $callback): array
    {
        $log = [];
        $oldTarget = $this->modx->setLogTarget(['target' => 'ARRAY', 'options' => ['var' => &$log]]);
        $oldLevel = $this->modx->setLogLevel(xPDO::LOG_LEVEL_ERROR);
        try {
            $callback();
        } finally {
            $this->modx->setLogLevel($oldLevel);
            $this->modx->setLogTarget($oldTarget);
        }
        return $log;
    }

    public function testDebugOutputIsCreatedIfEnabled()
    {
        $this->emo->options['show_debug'] = true;
        $this->emo->obfuscateEmail($this->body('<a href="mailto:a@example.com">Mail</a>'));
        $debug = $this->emo->options['debugString'];

        $this->assertStringStartsWith("\n<!-- Emo debugging\n", $debug);
        $this->assertStringEndsWith('-->', $debug);
        $this->assertStringContainsString('a@example.com', $debug);
        $this->assertStringContainsString('Email crypting took', $debug);
        $this->assertStringContainsString('<a class="emo_address" href="mailto:a@example.com">Mail</a>', $debug);
    }

    public function testNoDebugOutputIfDisabled()
    {
        $this->emo->options['show_debug'] = false;
        $this->emo->obfuscateEmail($this->body('<a href="mailto:a@example.com">Mail</a>'));

        $this->assertSame('', $this->emo->options['debugString']);
    }

    public function testMalformedUtf8IsNotChanged()
    {
        $source = $this->body("<p>a@example.com \xC3\x28</p>");
        $this->emo->options['show_debug'] = false;

        $this->assertSame($source, $this->emo->obfuscateEmail($source));
        $this->assertSame(0, $this->emo->options['addrCount']);
    }

    public function testMalformedUtf8IsLoggedIfDebugIsEnabled()
    {
        $source = $this->body("<p>a@example.com \xC3\x28</p>");
        $this->emo->options['show_debug'] = true;

        $log = $this->captureLog(function () use ($source, &$output) {
            $output = $this->emo->obfuscateEmail($source);
        });

        $this->assertSame($source, $output);
        $this->assertStringContainsString('malformed UTF-8', implode("\n", $log));
    }

    public function testRegexFailureKeepsTheContentAndLogsAnError()
    {
        // A link without a closing tag makes the lazy mailto pattern backtrack a lot
        $source = $this->body('<a href="mailto:foo">' . str_repeat('y', 5000));
        $oldBacktrackLimit = ini_get('pcre.backtrack_limit');
        $oldJit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '100');

        try {
            $log = $this->captureLog(function () use ($source, &$output) {
                $output = $this->emo->obfuscateEmail($source);
            });
        } finally {
            ini_set('pcre.backtrack_limit', $oldBacktrackLimit);
            ini_set('pcre.jit', $oldJit);
        }

        $this->assertSame($source, $output);
        $this->assertStringContainsString('could not be processed', implode("\n", $log));
    }

    public function testAddressesInAttributesAreNotObfuscated()
    {
        $source = $this->body(
            '<img src="x.png" alt="mail a@example.com" title=\'b@example.com\'>' .
            '<input type="text" value="c@example.com"><div data-mail="d@example.com" data-x="a>b">e@example.com</div>' .
            '<option value="f@example.com">f</option>'
        );
        $output = $this->emo->obfuscateEmail($source);

        $this->assertStringContainsString('alt="mail a@example.com" title=\'b@example.com\'>', $output);
        $this->assertStringContainsString('value="c@example.com"', $output);
        $this->assertStringContainsString('<div data-mail="d@example.com" data-x="a>b"><span id="_emoaddrId1">', $output);
        $this->assertStringContainsString('<option value="f@example.com">', $output);
        $this->assertCount(2, $this->emo->options['addrArray']);
        $this->assertSame('e@example.com', strip_tags($this->decryptAddress($this->emo->options['addrArray'], 1)));
    }

    public function testAddressesInTextAroundTagsAreObfuscated()
    {
        $output = $this->emo->obfuscateEmail($this->body('a@example.com<br>b@example.com<b>c@example.com</b>'));

        $this->assertStringNotContainsString('@example.com', $output);
        $this->assertCount(4, $this->emo->options['addrArray']);
        $this->assertStringContainsString('<br>', $output);
        $this->assertStringContainsString('<b>', $output);
    }

    public function testUnquotedMailtoLinkKeepsAValidTag()
    {
        $output = $this->emo->obfuscateEmail($this->body('<a href=mailto:a@example.com>Mail</a>'));

        $this->assertStringContainsString('<a href=mailto:a@example.com>Mail</a>', $output);
    }
}
