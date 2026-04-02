<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ImageGenerator;

use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter\ImagickAdapter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ImagickAdapterShadowTest extends TestCase
{
    private string $outFile = '';

    protected function setUp(): void
    {
        if (!extension_loaded('imagick') || !class_exists('Imagick'))
        {
            $this->markTestSkipped('Imagick extension is required');
        }

        $this->outFile = sys_get_temp_dir() . '/sm_imagick_shadow_' . uniqid() . '.png';
    }

    protected function tearDown(): void
    {
        if ($this->outFile !== '' && file_exists($this->outFile))
        {
            unlink($this->outFile);
        }
    }

    private function font(): string
    {
        $font = dirname(__DIR__, 3) . '/component/media/fonts/OpenSans-Bold.ttf';

        if (!file_exists($font))
        {
            $this->markTestSkipped('OpenSans-Bold.ttf not found at ' . $font);
        }

        return $font;
    }

    private function baseTemplate(array $overrides = []): array
    {
        return array_merge([
            'template-w'           => 300,
            'template-h'           => 150,
            'base-color-alpha'     => 100,
            'base-color'           => '#336699FF',
            'use-article-image'    => '0',
            'overlay_text'         => 1,
            'text-font'            => $this->font(),
            'font-size'            => 20,
            'text-color'           => '#ffffff',
            'text-align'           => 'left',
            'text-width'           => 260,
            'text-height'          => 120,
            'text-y-center'        => '0',
            'text-y-absolute'      => 15,
            'text-x-center'        => '0',
            'text-x-absolute'      => 15,
            'text-opacity'         => 100,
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
        $adapter = new ImagickAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate(), $this->outFile, null);

        $this->assertFileExists($this->outFile);
        $this->assertGreaterThan(0, filesize($this->outFile));
    }

    #[Test]
    public function shadowEnabledProducesDifferentOutputThanDisabled(): void
    {
        $offFile = sys_get_temp_dir() . '/sm_imagick_off_' . uniqid() . '.png';
        $onFile  = sys_get_temp_dir() . '/sm_imagick_on_'  . uniqid() . '.png';

        try
        {
            $adapter = new ImagickAdapter(80, false);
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
        $adapter = new ImagickAdapter(80, false);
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
        $adapter = new ImagickAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate([
            'text-shadow-enable'  => 1,
            'text-shadow-opacity' => 2.5,
        ]), $this->outFile, null);

        $this->assertFileExists($this->outFile);
    }

    #[Test]
    public function negativeBlurIsClamped(): void
    {
        $adapter = new ImagickAdapter(80, false);
        $adapter->makeImage('Drop Shadow Test', $this->baseTemplate([
            'text-shadow-enable' => 1,
            'text-shadow-blur'   => -1.0,
        ]), $this->outFile, null);

        $this->assertFileExists($this->outFile);
    }
}
