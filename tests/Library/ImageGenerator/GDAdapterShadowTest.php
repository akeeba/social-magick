<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ImageGenerator;

use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter\GDAdapter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GDAdapterShadowTest extends TestCase
{
    private string $outFile;

    protected function setUp(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext'))
        {
            $this->markTestSkipped('GD extension with FreeType support is required');
        }

        $this->outFile = sys_get_temp_dir() . '/sm_shadow_test_' . uniqid() . '.png';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->outFile))
        {
            unlink($this->outFile);
        }
    }

    private function font(): string
    {
        // normalizeFont() only accepts a bare file name resolved under the public root; the unit
        // bootstrap populates that root with a copy of the bundled font.
        $font = 'OpenSans-Bold.ttf';

        if (!is_file(rtrim(JPATH_PUBLIC, '/\\') . '/media/com_socialmagick/fonts/' . $font))
        {
            $this->markTestSkipped('The unit-test font fixture is missing; see tests/bootstrap.php.');
        }

        return $font;
    }

    private function baseTemplate(array $overrides = []): array
    {
        return array_merge([
            'template-w'           => 300,
            'template-h'           => 150,
            'base-color-alpha'     => 100,
            'base-color'           => '#336699',
            'use-article-image'    => '0',
            'overlay_text'         => 1,
            'text-font'            => $this->font(),
            'font-size'            => 20,
            'text-color'           => '#ffffff',
            'text-align'           => 'left',
            'text-width'           => 260,
            'text-height'          => 120,
            'text-y-center'        => 0,
            'text-y-absolute'      => 15,
            'text-x-center'        => 0,
            'text-x-absolute'      => 15,
            'text-opacity'         => 100.0,
            'text-stroke-color'    => '#000000',
            'text-stroke-width'    => 0,
            'text-shadow-enable'   => 0,
            'text-shadow-color'    => '#000000',
            'text-shadow-offset-x' => 4,
            'text-shadow-offset-y' => 4,
            'text-shadow-blur'     => 3.0,
            'text-shadow-opacity'  => 0.6,
        ], $overrides);
    }

    #[Test]
    public function shadowDisabledProducesFile(): void
    {
        $adapter = new GDAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate(), $this->outFile, null);

        $this->assertFileExists($this->outFile);
        $this->assertGreaterThan(0, filesize($this->outFile));
    }

    #[Test]
    public function shadowEnabledProducesDifferentOutputThanDisabled(): void
    {
        $offFile = sys_get_temp_dir() . '/sm_shadow_off_' . uniqid() . '.png';
        $onFile  = sys_get_temp_dir() . '/sm_shadow_on_'  . uniqid() . '.png';

        try
        {
            $adapter = new GDAdapter(80, false);
            $adapter->makeImage('Drop Shadow Test', $this->baseTemplate(['text-shadow-enable' => 0]), $offFile, null);
            $adapter->makeImage('Drop Shadow Test', $this->baseTemplate(['text-shadow-enable' => 1]), $onFile,  null);

            $this->assertFileExists($offFile);
            $this->assertFileExists($onFile);
            $this->assertNotEquals(
                file_get_contents($offFile),
                file_get_contents($onFile),
                'Shadow-enabled image should differ in pixel content from shadow-disabled image'
            );
        }
        finally
        {
            @unlink($offFile);
            @unlink($onFile);
        }
    }

    #[Test]
    public function shadowWithStrokeProducesFile(): void
    {
        $adapter = new GDAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate([
            'text-stroke-width'    => 2,
            'text-shadow-enable'   => 1,
            'text-shadow-offset-x' => 3,
            'text-shadow-offset-y' => 3,
            'text-shadow-blur'     => 2.0,
            'text-shadow-opacity'  => 0.8,
        ]), $this->outFile, null);

        $this->assertFileExists($this->outFile);
    }

    #[Test]
    public function shadowOpacityAboveOneIsClamped(): void
    {
        // opacity 2.5 → clamped to 1.0 → GD alpha = 0 (fully opaque shadow)
        // Should not throw or produce a corrupt image
        $adapter = new GDAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate([
            'text-shadow-enable'  => 1,
            'text-shadow-opacity' => 2.5,
        ]), $this->outFile, null);

        $this->assertFileExists($this->outFile);
    }

    #[Test]
    public function negativeBlurIsClamped(): void
    {
        // blur -1.0 → clamped to 0.0 → blurPasses = max(1, round(0.0 * 2)) = 1 pass
        $adapter = new GDAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate([
            'text-shadow-enable' => 1,
            'text-shadow-blur'   => -1.0,
        ]), $this->outFile, null);

        $this->assertFileExists($this->outFile);
    }
}
