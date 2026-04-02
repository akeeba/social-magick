# Text Drop Shadow — Design Spec

**Date:** 2026-04-02
**Status:** Approved

## Overview

Add optional drop-shadow rendering for overlay text in SocialMagick templates. The shadow uses the same font and font size as the main text and is rendered behind the stroke (if any) and fill text. Both GD and Imagick adapters are extended. Six new template parameters control the feature.

## Template Parameters

Six new fields are added to the `text` fieldset in `component/backend/forms/template.xml`, immediately after the existing stroke fields:

| Field name | Type | Default | `showon` condition |
|---|---|---|---|
| `text-shadow-enable` | radio switcher | `0` | `overlay_text:1` |
| `text-shadow-color` | color (hex) | `#000000` | `overlay_text:1[AND]text-shadow-enable:1` |
| `text-shadow-offset-x` | integer | `4` | `overlay_text:1[AND]text-shadow-enable:1` |
| `text-shadow-offset-y` | integer | `4` | `overlay_text:1[AND]text-shadow-enable:1` |
| `text-shadow-blur` | float (text field) | `3.0` | `overlay_text:1[AND]text-shadow-enable:1` |
| `text-shadow-opacity` | float (text field) | `0.6` | `overlay_text:1[AND]text-shadow-enable:1` |

`text-shadow-blur` is a unified sigma value. GD internally multiplies it by 2.0 to get the number of `IMG_FILTER_GAUSSIAN_BLUR` passes, making the visual result roughly equivalent across adapters at the same configured value.

`text-shadow-opacity` follows the convention 0.0 = fully transparent, 1.0 = fully opaque. GD converts internally via `(1.0 - $opacity) * 127` because GD's alpha scale runs in the opposite direction.

Negative values are valid for `text-shadow-offset-x` and `text-shadow-offset-y`.

## Data Flow

`makeImage()` in both adapters extracts shadow parameters from `$template` and passes them to `renderOverlayText()`, following the exact same pattern as the existing stroke parameters:

```php
$shadowEnabled = (bool)  ($template['text-shadow-enable']   ?? false);
$shadowColor   = (string)($template['text-shadow-color']    ?? '#000000');
$shadowOffsetX = (int)   ($template['text-shadow-offset-x'] ?? 4);
$shadowOffsetY = (int)   ($template['text-shadow-offset-y'] ?? 4);
$shadowBlur    = (float) ($template['text-shadow-blur']     ?? 3.0);
$shadowOpacity = (float) ($template['text-shadow-opacity']  ?? 0.6);
```

These six values are then threaded through `renderOverlayText()` down into the adapter-specific text rendering logic.

## Rendering Order

Shadow is always behind stroke and fill text:

1. Shadow (blurred, offset, semi-transparent)
2. Stroke (existing)
3. Fill text (existing)

## GDAdapter

### Method signature changes

`renderOverlayText()` gains six new parameters after `$strokeWidth`:

```php
private function renderOverlayText(
    string $text, array $template, &$image,
    string $strokeColor = '', int $strokeWidth = 0,
    bool $shadowEnabled = false, string $shadowColor = '#000000',
    int $shadowOffsetX = 4, int $shadowOffsetY = 4,
    float $shadowBlur = 3.0, float $shadowOpacity = 0.6
): void
```

`renderText()` gains the same six new parameters after `$strokeWidth`.

### Shadow rendering in `renderText()`

Inserted before the existing stroke rendering block:

1. Compute GD alpha: `$gdAlpha = (int) round((1.0 - $shadowOpacity) * 127)`
2. Compute blur passes: `$blurPasses = max(1, (int) round($shadowBlur * 2.0))`
3. Allocate shadow color with alpha: `imagecolorallocatealpha($image, $r, $g, $b, $gdAlpha)`
4. For each line, call `imagettftext()` at `($x1 + $shadowOffsetX, $y1 + $shadowOffsetY)` using the shadow color resource
5. Run `imagefilter($image, IMG_FILTER_GAUSSIAN_BLUR)` `$blurPasses` times

The shadow coordinates use the same `$x1`, `$y1` base as fill text (which already incorporates the 50px padding, stroke width offset, and vertical centering).

## ImagickAdapter

### Method signature changes

`renderOverlayText()` gains the same six new parameters after `$strokeWidth`.

### Shadow rendering in `renderOverlayText()`

After `$theText` (the stroke+fill composite) is fully built and before opacity is applied to it:

1. Clone `$theText` → `$shadowLayer`
2. Recolor `$shadowLayer` to shadow color using `clutImage` (same technique used for text and stroke color throughout this method)
3. Blur: `$shadowLayer->blurImage(0, $shadowBlur)` (radius 0, sigma = blur factor)
4. Apply opacity: `$shadowLayer->evaluateImage(Imagick::EVALUATE_MULTIPLY, $shadowOpacity, Imagick::CHANNEL_ALPHA)`
5. Composite `$shadowLayer` onto `$image` at `($xPos + $shadowOffsetX, $yPos + $shadowOffsetY)` using `COMPOSITE_DEFAULT`
6. Destroy `$shadowLayer`
7. Continue with existing opacity + composite of `$theText` at `($xPos, $yPos)`

## Language Strings

New entries in `component/backend/language/en-GB/com_socialmagick.ini`:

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
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_BLUR_DESC="Gaussian blur factor for the shadow softness. Higher values produce a softer, more diffuse shadow. A value of 3.0 is a good starting point."
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OPACITY_LABEL="Shadow Opacity"
COM_SOCIALMAGICK_TEMPLATES_FIELD_PARAM_TEXT_SHADOW_OPACITY_DESC="Shadow opacity from 0.0 (fully transparent) to 1.0 (fully opaque). A value of 0.6 is a good starting point."
```

## Files Changed

| File | Change |
|---|---|
| `component/backend/forms/template.xml` | Add 6 shadow fields to `text` fieldset |
| `component/backend/src/Library/ImageGenerator/Adapter/GDAdapter.php` | Extend `makeImage()`, `renderOverlayText()`, `renderText()` |
| `component/backend/src/Library/ImageGenerator/Adapter/ImagickAdapter.php` | Extend `makeImage()`, `renderOverlayText()` |
| `component/backend/language/en-GB/com_socialmagick.ini` | Add 12 new language strings |

## Non-Goals

- No shadow for background images or extra images, only overlay text
- No per-line shadow configuration
- No shadow blur direction control (always symmetric)
