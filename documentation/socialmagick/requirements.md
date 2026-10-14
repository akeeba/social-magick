# Server requirements

The PHP and Joomla version requirements for SocialMagick can be found in our [Compatibility
page](https://www.akeeba.com/compatiblity.html).

> [!NOTE]
> These version limits are _actively enforced_ by the software itself, not just documented. This is part of our
> compliance with the European Union Cyber Resilience Act (EU CRA): we can only vouch for the security of our software,
> and honour our security risk assessment, within the specific PHP and Joomla versions it was designed for.
>
> If your site's PHP or Joomla version falls outside the range supported by the installed version of SocialMagick, the
> component's backend will refuse to run and will display a clear error message telling you whether you need to upgrade
> PHP, upgrade Joomla, or upgrade (or, rarely, downgrade) SocialMagick itself. All of SocialMagick's plugins — the
> System plugin that injects the OpenGraph tags, the per-content-type plugins (Articles, Categories, Contacts, Contact
> Categories, Menus), and the Scheduled Task plugin that removes old generated images — will simply not load at all in
> an incompatible environment, with no error of their own; Joomla has no way to explain _why_ a plugin failed to load.
> If OpenGraph images stop appearing, or a scheduled `socialmagick.removeoldimages` task starts failing, after a PHP or
> Joomla upgrade, check **Components**, **SocialMagick** first — it will tell you exactly what needs to be upgraded.

Beyond that, you need to have installed and enabled either the `imagick` or `gd` extension in PHP. If you are not sure
if this is the case, please check out [our instructions](managing-php-image-exts.md#which-ext-is-installed). If you need
to enable one of the two extensions, we strongly recommend the `imagick` extension which allows PHP to use the more
powerful and flexible ImageMagick library for image manipulation. You can learn how to do so by reading [our
instructions on enabling `imagick`](enable-imagemagick.md).

> [!TIP]
> We strongly recommend using the `imagick` extension whenever you can. It renders colour much better, it is faster, and
> it supports SVG files.
>
> The `gd` extension is older, it does not render colour as well (the colours look either washed out or with too much
> contrast compared to what you see on your browser and the image source file), it is slower, and it does NOT support
> SVG files at all.
