# ![SocialMagick](https://github.com/akeeba/social-magick/blob/main/assets/banner/banner.png?raw=true)

Automatically generate OpenGraph data and images for Joomla! content.

## What is this

This plugin allows you to automatically generate OpenGraph images for your site's pages, superimposing text and graphics over an image or a solid colour background. OpenGraph images are used by social media sites when sharing a URL to any of your site's pages on them.

> [!TIP]
> If you want to preview your site's OpenGraph images you can use third-party sites such as [metatags.io](https://metatags.io/) and [opengraph.dev](https://opengraph.dev/).

## Requirements

This extension has the following minimum requirements:

* Joomla 5.4 or later
* PHP 8.1, 8.2, 8.3, or 8.4
* The Imagick or GD PHP extension is installed and enabled. (If you're not sure how to do this, ask your host.)

## Building from source

You can build the installable package yourself. You need a Linux or macOS environment (WSL2 on Windows is fine), with PHP CLI 8.1+, [Composer](https://getcomposer.org), [Phing](https://www.phing.info), and the [sass](https://sass-lang.com/install/) CLI in your `$PATH`.

The build uses shared Phing infrastructure from [akeeba/buildfiles-public](https://github.com/akeeba/buildfiles-public), which must be checked out as a sibling directory **named `buildfiles`**:

```bash
git clone https://github.com/akeeba/buildfiles-public.git buildfiles
git clone https://github.com/akeeba/social-magick.git
cd buildfiles
composer install
cd social-magick
composer install
phing git
```

The installable package is created in the `release` directory. Note that:

- `composer install` is required before building; the packager only assembles files already on disk and does not resolve dependencies.
- `phing git` recompiles the SCSS stylesheets, which is why the `sass` CLI is required even though the compiled CSS is included in the repository.
- The unit tests run with a plain `phpunit` (PHPUnit 11, installed globally). The Docker-based end-to-end suite under `tests/integration` is only available to Akeeba staff as it requires an internal version of `buildfiles` which contains the common code for these tests.
- Targets which upload releases or documentation to our servers only work with our internal buildfiles and credentials.

## Quick start

* Download and install the ZIP file.
* Review the templates in Components, SocialMagick, Templates.
* Edit the menu item you want to have OpenGraph images automatically generated. It is in the “OpenGraph images” tab.
* Set “Generate OpenGraph images” to Yes.
* Select a template, e.g. the Solid template.
* Save your menu item.
* Go to [metatags.io](https://metatags.io/) and paste the URL to the page of your site that corresponds to the menu item you selected. You can now see that it has a preview image.

If you have menu items with core content (Joomla articles) categories and articles which make use of images, you can select the Overlay template. You will need to set the “Extra image source” option to “Intro image” or “Full Article image”, depending on which image you want to use.

The templates provided are meant as examples; while you are welcome to use them on your live site, you can also replace the template images with ones that do not have the SocialMagick watermark.

## History

This plugin was conceived in 2021 by Crystal Dionysopoulos of Lucid Fox. The code was written and had been maintained by us, with Crystal acting as the creative director. In 2025 Crystal decided to step back and transfer full ownership of the product back to us.
