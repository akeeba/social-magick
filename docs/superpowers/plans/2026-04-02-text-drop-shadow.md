# Text Drop Shadow Implementation Plan

> **For agentic workers:** REQUIRED: Use superpowers:subagent-driven-development (if subagents available) or superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add configurable drop-shadow rendering for overlay text in both GD and Imagick image adapters, controlled by six new template form fields.

**Architecture:** Shadow parameters are extracted in `makeImage()` alongside the existing stroke parameters and threaded through `renderOverlayText()` into the adapter-specific rendering logic. In GD, the shadow is rendered onto an isolated canvas that is blurred then composited onto the text canvas before stroke and fill. In Imagick, the completed stroke+fill composite is cloned, recoloured to the shadow colour, and blurred before being composited at an offset.

**Tech Stack:** PHP 8.1+, GD extension (`imagecreatetruecolor`, `imagefilter`, `imagettftext`), Imagick extension (`gaussianBlurImage`, `clutImage`, `evaluateImage`), Joomla 5.3+ form XML, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-04-02-text-drop-shadow-design.md`

---

## Chunk 1: Config — language strings and form fields

### Task 1: Language strings

**Files:**
- Modify: `component/backend/language/en-GB/com_socialmagick.ini`

- [ ] **Step 1: Add 12 language strings after the existing stroke strings**

Find the block starting with `COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_STROKE_COLOR_LABEL` (around line 313). Immediately after the four stroke lines, insert:

```ini
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_ENABLE_LABEL="Text Drop Shadow"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_ENABLE_DESC="Enable a soft drop shadow behind the overlay text."
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_COLOR_LABEL="Shadow Colour"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_COLOR_DESC="The colour of the drop shadow."
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_X_LABEL="Shadow Offset X"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_X_DESC="Horizontal shadow offset in pixels. Negative values shift the shadow to the left."
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_Y_LABEL="Shadow Offset Y"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_Y_DESC="Vertical shadow offset in pixels. Negative values shift the shadow upward."
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_BLUR_LABEL="Shadow Blur"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_BLUR_DESC="Gaussian blur factor for the shadow softness. Higher values produce a softer shadow. A value of 3.0 is a good starting point."
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OPACITY_LABEL="Shadow Opacity"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OPACITY_DESC="Shadow opacity from 0.0 (fully transparent) to 1.0 (fully opaque). A value of 0.6 is a good starting point."
```

- [ ] **Step 2: Commit**

```bash
git add component/backend/language/en-GB/com_socialmagick.ini
git commit -m "Add language strings for text drop shadow fields"
```

---

### Task 2: Template form fields

**Files:**
- Modify: `component/backend/forms/template.xml`

- [ ] **Step 1: Add 6 shadow fields after the `text-stroke-width` field**

Find the closing `/>` of the `text-stroke-width` field (search for `name="text-stroke-width"`). Immediately after that `/>`, insert:

```xml
        <field
                name="text-shadow-enable"
                type="radio"
                layout="joomla.form.field.radio.switcher"
                label="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_ENABLE_LABEL"
                description="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_ENABLE_DESC"
                class="btn-group btn-group-yesno"
                default="0"
                showon="overlay_text:1"
        >
            <option value="0">JNO</option>
            <option value="1">JYES</option>
        </field>

        <field
                name="text-shadow-color"
                type="color"
                label="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_COLOR_LABEL"
                description="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_COLOR_DESC"
                default="#000000"
                format="hex"
                showon="overlay_text:1[AND]text-shadow-enable:1"
        />

        <field
                name="text-shadow-offset-x"
                type="text"
                label="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_X_LABEL"
                description="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_X_DESC"
                filter="integer"
                default="4"
                showon="overlay_text:1[AND]text-shadow-enable:1"
        />

        <field
                name="text-shadow-offset-y"
                type="text"
                label="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_Y_LABEL"
                description="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OFFSET_Y_DESC"
                filter="integer"
                default="4"
                showon="overlay_text:1[AND]text-shadow-enable:1"
        />

        <field
                name="text-shadow-blur"
                type="text"
                label="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_BLUR_LABEL"
                description="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_BLUR_DESC"
                filter="float"
                default="3.0"
                showon="overlay_text:1[AND]text-shadow-enable:1"
        />

        <field
                name="text-shadow-opacity"
                type="text"
                label="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OPACITY_LABEL"
                description="COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OPACITY_DESC"
                filter="float"
                default="0.6"
                showon="overlay_text:1[AND]text-shadow-enable:1"
        />
```

- [ ] **Step 2: Commit**

```bash
git add component/backend/forms/template.xml
git commit -m "Add text drop shadow fields to template form"
```

---

## Chunk 2: GDAdapter shadow rendering

### Task 3: GDAdapter — tests first

The tests use `component/media/fonts/OpenSans-Bold.ttf` (present in the repo). The `makeImage()` call only invokes Joomla's `HTMLHelper` when `base-image` is set, so omitting `base-image` from the test template avoids all Joomla dependencies. `normalizeFont()` short-circuits to the passed absolute path when the file exists.

The key TDD test: shadow-enabled output must differ from shadow-disabled output (same text, same template, only `text-shadow-enable` toggled). This test **fails before implementation** (both outputs are identical since shadow params are currently ignored) and **passes after** (shadow changes pixel values).

**Files:**
- Create: `tests/Library/ImageGenerator/GDAdapterShadowTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Library/ImageGenerator/GDAdapterShadowTest.php`:

```php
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
```

- [ ] **Step 2: Run tests to confirm the key test fails**

```bash
~/.config/composer/vendor/bin/phpunit tests/Library/ImageGenerator/GDAdapterShadowTest.php --no-coverage
```

Expected: `shadowEnabledProducesDifferentOutputThanDisabled` **FAILS** (both files are identical because shadow params are currently ignored). The other tests may pass or be skipped depending on GD availability.

- [ ] **Step 3: Commit the test file**

```bash
git add tests/Library/ImageGenerator/GDAdapterShadowTest.php
git commit -m "Add failing GDAdapter shadow tests"
```

---

### Task 4: GDAdapter — implement shadow rendering

**Files:**
- Modify: `component/backend/src/Library/ImageGenerator/Adapter/GDAdapter.php`

**How `makeImage()` currently handles stroke** (lines 111–114 — use as the model):
```php
$strokeColor = $template['text-stroke-color'] ?? '#000000';
$strokeWidth = $template['text-stroke-width'] ?? 0;
$this->renderOverlayText($text, $template, $image, $strokeColor, $strokeWidth);
```

**Current `renderOverlayText()` signature** (line 530):
```php
private function renderOverlayText(string $text, array $template, &$image, string $strokeColor = '', int $strokeWidth = 0): void
```

**Current `renderText()` signature** (line 591):
```php
private function renderText(string $text, string $color, string $alignment, string $font, float $fontSize, int $maxWidth, int $maxHeight, bool $centerTextVertically, float $lineSpacing = 1.35, string $strokeColor = '', int $strokeWidth = 0)
```

**Current `renderText()` call inside `renderOverlayText()`** (line 545–546):
```php
[$textImage, $textImageWidth, $textImageHeight]
    = $this->renderText($text, $template['text-color'], $template['text-align'], $fontPath, $fontSize, $template['text-width'], $template['text-height'], $template['text-y-center'] == 1, 1.35, $strokeColor, $strokeWidth);
```

**Rendering order inside `renderText()`**: the shadow block goes **before** the existing `if (!empty($strokeColor) && $strokeWidth > 0)` stroke block (around line 682).

- [ ] **Step 1: Extend `makeImage()` to extract and pass shadow params**

Find the three lines starting `$strokeColor = $template['text-stroke-color']` and replace them with:

```php
$strokeColor   = $template['text-stroke-color'] ?? '#000000';
$strokeWidth   = (int) ($template['text-stroke-width'] ?? 0);
$shadowEnabled = (bool) ($template['text-shadow-enable'] ?? false);
$shadowColor   = (string) ($template['text-shadow-color'] ?? '#000000');
$shadowOffsetX = (int) ($template['text-shadow-offset-x'] ?? 4);
$shadowOffsetY = (int) ($template['text-shadow-offset-y'] ?? 4);
$shadowBlur    = max(0.0, (float) ($template['text-shadow-blur'] ?? 3.0));
$shadowOpacity = min(1.0, max(0.0, (float) ($template['text-shadow-opacity'] ?? 0.6)));
$this->renderOverlayText($text, $template, $image, $strokeColor, $strokeWidth, $shadowEnabled, $shadowColor, $shadowOffsetX, $shadowOffsetY, $shadowBlur, $shadowOpacity);
```

- [ ] **Step 2: Update `renderOverlayText()` signature and forward shadow params to `renderText()`**

Replace the current `renderOverlayText()` signature and its `renderText()` call:

New signature:
```php
private function renderOverlayText(string $text, array $template, &$image, string $strokeColor = '', int $strokeWidth = 0, bool $shadowEnabled = false, string $shadowColor = '#000000', int $shadowOffsetX = 4, int $shadowOffsetY = 4, float $shadowBlur = 3.0, float $shadowOpacity = 0.6): void
```

Replace the `renderText()` call (was line 545–546) with:
```php
[$textImage, $textImageWidth, $textImageHeight]
    = $this->renderText($text, $template['text-color'], $template['text-align'], $fontPath, $fontSize, $template['text-width'], $template['text-height'], $template['text-y-center'] == 1, 1.35, $strokeColor, $strokeWidth, $shadowEnabled, $shadowColor, $shadowOffsetX, $shadowOffsetY, $shadowBlur, $shadowOpacity);
```

- [ ] **Step 3: Update `renderText()` signature**

Replace the current `renderText()` signature with:
```php
private function renderText(string $text, string $color, string $alignment, string $font, float $fontSize, int $maxWidth, int $maxHeight, bool $centerTextVertically, float $lineSpacing = 1.35, string $strokeColor = '', int $strokeWidth = 0, bool $shadowEnabled = false, string $shadowColor = '#000000', int $shadowOffsetX = 4, int $shadowOffsetY = 4, float $shadowBlur = 3.0, float $shadowOpacity = 0.6)
```

- [ ] **Step 4: Add the shadow rendering block inside `renderText()`**

Locate the comment `// Render stroke if specified` (currently around line 682). Insert the following block immediately **before** that comment:

```php
// Render shadow (if enabled) onto a separate canvas, blur it, then composite onto $image
if ($shadowEnabled)
{
    $shadowRGBA    = $this->hexToRGBA($shadowColor);
    $gdAlpha       = (int) round((1.0 - $shadowOpacity) * 127);
    $blurPasses    = max(1, (int) round($shadowBlur * 2.0));

    // Compute yOffset and centerYOffset the same way as the fill-text block below
    $boundingBoxShadow   = imagettfbbox($fontSize, 0, $font, $lines[0]['text']);
    $yOffsetShadow       = -$boundingBoxShadow[7] + 1;
    $centerYOffsetShadow = 0;

    if ($centerTextVertically)
    {
        $centerYOffsetShadow = (int) ceil(($maxHeight - $textHeight) / 2.0);
    }

    // Create an isolated transparent canvas for the shadow
    $shadowCanvas = imagecreatetruecolor($maxWidth + 100, $maxHeight + 100);
    imagealphablending($shadowCanvas, false);
    $shadowTransparent = imagecolorallocatealpha($shadowCanvas, 0, 0, 0, 127);
    imagefilledrectangle($shadowCanvas, 0, 0, $maxWidth + 100, $maxHeight + 100, $shadowTransparent);
    imagealphablending($shadowCanvas, true);

    $shadowColorResource = imagecolorallocatealpha(
        $shadowCanvas,
        $shadowRGBA[0],
        $shadowRGBA[1],
        $shadowRGBA[2],
        $gdAlpha
    );

    foreach ($lines as $line)
    {
        $x1Shadow = (int) (50 + $line['x'] + $strokeWidth);
        $y1Shadow = (int) (50 + $line['y'] + $centerYOffsetShadow + $strokeWidth);

        imagettftext(
            $shadowCanvas,
            $fontSize,
            0,
            $x1Shadow + $shadowOffsetX,
            $y1Shadow + (int) $yOffsetShadow + $shadowOffsetY,
            $shadowColorResource,
            $font,
            $line['text']
        );
    }

    // Blur the shadow canvas
    for ($i = 0; $i < $blurPasses; $i++)
    {
        imagefilter($shadowCanvas, IMG_FILTER_GAUSSIAN_BLUR);
    }

    // Composite the blurred shadow onto the main canvas (alpha blending enabled on destination)
    imagealphablending($image, true);
    imagecopy($image, $shadowCanvas, 0, 0, 0, 0, $maxWidth + 100, $maxHeight + 100);

    imagedestroy($shadowCanvas);
}
```

- [ ] **Step 5: Run tests**

```bash
~/.config/composer/vendor/bin/phpunit tests/Library/ImageGenerator/GDAdapterShadowTest.php --no-coverage
```

Expected: All 5 tests **PASS** (or are skipped if GD not available). In particular, `shadowEnabledProducesDifferentOutputThanDisabled` now passes because the shadow changes the output pixels.

- [ ] **Step 6: Run the full test suite to check for regressions**

```bash
~/.config/composer/vendor/bin/phpunit --no-coverage
```

Expected: All previously passing tests still pass.

- [ ] **Step 7: Commit**

```bash
git add component/backend/src/Library/ImageGenerator/Adapter/GDAdapter.php
git commit -m "Implement text drop shadow in GDAdapter"
```

---

## Chunk 3: ImagickAdapter shadow rendering

### Task 5: ImagickAdapter — tests first

Same TDD approach: shadow-enabled output must differ from shadow-disabled. Skipped if Imagick not available.

**Files:**
- Create: `tests/Library/ImageGenerator/ImagickAdapterShadowTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Library/ImageGenerator/ImagickAdapterShadowTest.php`:

```php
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
    private string $outFile;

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
        if (file_exists($this->outFile))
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
```

- [ ] **Step 2: Run tests to confirm the key test fails**

```bash
~/.config/composer/vendor/bin/phpunit tests/Library/ImageGenerator/ImagickAdapterShadowTest.php --no-coverage
```

Expected: `shadowEnabledProducesDifferentOutputThanDisabled` **FAILS** (both files identical). Others may pass or be skipped.

- [ ] **Step 3: Commit the test file**

```bash
git add tests/Library/ImageGenerator/ImagickAdapterShadowTest.php
git commit -m "Add failing ImagickAdapter shadow tests"
```

---

### Task 6: ImagickAdapter — implement shadow rendering

**Files:**
- Modify: `component/backend/src/Library/ImageGenerator/Adapter/ImagickAdapter.php`

**How `makeImage()` currently handles stroke** (lines 175–178 — use as the model):
```php
$strokeColor = $template['text-stroke-color'] ?? '#000000';
$strokeWidth = $template['text-stroke-width'] ?? 0;
$this->renderOverlayText($text, $template, $image, $strokeColor, $strokeWidth);
```

**Current `renderOverlayText()` signature** (line 370):
```php
private function renderOverlayText(string $text, array $template, Imagick &$image, string $strokeColor = '', int $strokeWidth = 0): void
```

**Insertion point for shadow block** inside `renderOverlayText()`: after the `if (isset($strokeCanvas))` merge block (lines 573–588 in the current file) AND after `$xPos`/`$yPos` are computed (lines 484–498), but before the `$this->applyImageEffectOpacity($theText, ...)` call (line 592). The code region looks like:

```php
// <<< stroke merge block (lines 572-588) ends here >>>
// $xPos / $yPos were set above (lines 484-498)

// <<< INSERT SHADOW BLOCK HERE >>>

// Apply opacity to $theText
$this->applyImageEffectOpacity($theText, $template, 'text-');

// Composite...
$image->compositeImage($theText, Imagick::COMPOSITE_DEFAULT, (int) $xPos, (int) $yPos);
```

**`clutImage` colour replacement technique** (used throughout `renderOverlayText()`):
```php
$clut      = new Imagick();
$colorPixel = new ImagickPixel($hexColor);
$clut->newImage(1, 1, $colorPixel);
$colorPixel->destroy();
$targetImage->clutImage($clut, 7);  // channel 7 = RGB only, alpha preserved
$clut->destroy();
```

- [ ] **Step 1: Extend `makeImage()` to extract and pass shadow params**

Find the three lines starting `$strokeColor = $template['text-stroke-color']` in `makeImage()` and replace them with:

```php
$strokeColor   = $template['text-stroke-color'] ?? '#000000';
$strokeWidth   = (int) ($template['text-stroke-width'] ?? 0);
$shadowEnabled = (bool) ($template['text-shadow-enable'] ?? false);
$shadowColor   = (string) ($template['text-shadow-color'] ?? '#000000');
$shadowOffsetX = (int) ($template['text-shadow-offset-x'] ?? 4);
$shadowOffsetY = (int) ($template['text-shadow-offset-y'] ?? 4);
$shadowBlur    = max(0.0, (float) ($template['text-shadow-blur'] ?? 3.0));
$shadowOpacity = min(1.0, max(0.0, (float) ($template['text-shadow-opacity'] ?? 0.6)));
$this->renderOverlayText($text, $template, $image, $strokeColor, $strokeWidth, $shadowEnabled, $shadowColor, $shadowOffsetX, $shadowOffsetY, $shadowBlur, $shadowOpacity);
```

- [ ] **Step 2: Update `renderOverlayText()` signature**

Replace the current signature with:

```php
private function renderOverlayText(string $text, array $template, Imagick &$image, string $strokeColor = '', int $strokeWidth = 0, bool $shadowEnabled = false, string $shadowColor = '#000000', int $shadowOffsetX = 4, int $shadowOffsetY = 4, float $shadowBlur = 3.0, float $shadowOpacity = 0.6): void
```

- [ ] **Step 3: Add the shadow block inside `renderOverlayText()`**

Find the comment `// Apply opacity to $theText` (currently after the stroke-merge block). Insert the following block immediately **before** that comment:

```php
// Render shadow (if enabled): clone the complete stroke+fill composite, recolour to shadow
// colour, blur it, apply opacity, and composite it at the offset position behind $theText.
if ($shadowEnabled)
{
    $shadowLayer = clone $theText;

    // Recolour the shadow layer using a 1×1 CLUT (RGB channels only; alpha is preserved)
    $shadowClut       = new Imagick();
    $shadowColorPixel = new ImagickPixel($shadowColor);
    $shadowClut->newImage(1, 1, $shadowColorPixel);
    $shadowColorPixel->destroy();
    $shadowLayer->clutImage($shadowClut, 7);
    $shadowClut->destroy();

    // Blur
    $shadowLayer->gaussianBlurImage(0, $shadowBlur);

    // Apply opacity
    $shadowLayer->evaluateImage(Imagick::EVALUATE_MULTIPLY, $shadowOpacity, Imagick::CHANNEL_ALPHA);

    // Composite shadow behind the text
    $image->compositeImage(
        $shadowLayer,
        Imagick::COMPOSITE_DEFAULT,
        (int) $xPos + $shadowOffsetX,
        (int) $yPos + $shadowOffsetY
    );

    $shadowLayer->destroy();
}
```

- [ ] **Step 4: Run tests**

```bash
~/.config/composer/vendor/bin/phpunit tests/Library/ImageGenerator/ImagickAdapterShadowTest.php --no-coverage
```

Expected: All 5 tests **PASS** (or skipped). `shadowEnabledProducesDifferentOutputThanDisabled` now passes.

- [ ] **Step 5: Run the full test suite**

```bash
~/.config/composer/vendor/bin/phpunit --no-coverage
```

Expected: All previously passing tests still pass.

- [ ] **Step 6: Commit**

```bash
git add component/backend/src/Library/ImageGenerator/Adapter/ImagickAdapter.php
git commit -m "Implement text drop shadow in ImagickAdapter"
```
