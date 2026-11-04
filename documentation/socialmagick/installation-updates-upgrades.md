# Installation, updates and upgrades

## <a id="installing"></a>Installing Akeeba SocialMagick

Installing Akeeba SocialMagick is no different from installing any other Joomla!® extension on your site. You can read
the complete instructions for installing Joomla! extensions on the [official help
page](https://docs.joomla.org/Installing_an_extension). Throughout this chapter we assume that you are familiar with
these instructions and we will try not to duplicate them.

> [!CAUTION]
> **DO NOT EXTRACT THE ZIP FILE YOU DOWNLOAD FROM OUR SITE.**
>
> Akeeba SocialMagick is shipped as a `package` extension. This is a special type of Joomla extension which consists of
> several extensions, linked together. If you install the contained extensions individually, Joomla will not know they
> are meant to function as a coordinated set of extensions. As a result, it will not show you updates for Akeeba
> SocialMagick, and will tell you that it has no update information when you try to update to a newer version of
> Joomla!.
>
> If you have accidentally done that download the ZIP file from our site and install it, twice in a row, without
> uninstalling it before or in between. This will tell Joomla that the extensions you installed separately belong
> together and let it repair this link between the extensions in your database's `#__extensions` table, where `#__` is
> the table name prefix used by your site.

### Installing or manually updating the extension

We recommend using the Upload And Install method for installing SocialMagick, just like any other Joomla extension.

Keep in mind that installing and updating Akeeba SocialMagick (and almost all Joomla! extensions) is actually the same
thing. If you want to update Akeeba SocialMagick you **MUST NOT** uninstall it before installing the new version. When
you uninstall Akeeba SocialMagick you will lose all your templates and component-level options. This is definitely
something you do not want to happen! Instead, simply install the new version on top of the old one. Joomla! will figure
out that you are doing an update and will treat it as such, automatically.

> [!TIP]
> If you find that after installing or updating Akeeba SocialMagick it is missing some features or doesn't work, please
> try installing the same version a second time, without uninstalling the component. The reason is that very few times
> the Joomla! extensions installer code gets confused and fails to copy some files or entire folders. By repeating the
> installation you force it to copy the missing files and folders, solving the problem.

#### <a id="installing-upload"></a>Upload and install.

You can download the latest installation packages our site's [download page](https://www.akeeba.com/downloads.html). If
you have an older version of Joomla! or PHP please consult our [Compatibility
page](https://www.akeeba.com/compatibility.html) to find the version of Akeeba SocialMagick compatible with your Joomla!
and PHP versions. In either case click on the version you want to download and install.

All Akeeba SocialMagick installation packages contain the component and all of its associated extensions. Installing it
will install all of these items automatically. It can also be used to upgrade Akeeba SocialMagick; just install it
_without_ uninstalling the previous release.

In any case, do not extract the ZIP files yet!

> [!WARNING]
> **Attention Mac OS X users**! Safari, the default web server provided to you by Apple, is automatically extracting the
> ZIP file into a directory and removes the ZIP file. In order to install the extension through Joomla!'s extensions
> installer you must select that directory, right-click on it and select Compress to get a ZIP file of its contents.

Log in to your site's administrator section. Click on **Extensions**, **Manage** link on the top menu. Please click on
the **Upload Package File** tab. Drag and drop the installation ZIP file you had previously downloaded to start the
upload and the installation. After a short while, Joomla!™ will tell you that the component has been installed.

> [!WARNING]
> Akeeba SocialMagick is a big extension. Some servers do not allow you to upload files that big. If this is the case
> you can follow [our installation troubleshooting
> instructions](https://www.akeeba.com/documentation/brs/troubleshooting.html) under "You get an error about the package
> not being uploaded to the server".
>
> If you have WAMPServer (or any other prepackaged local server), please note that its default configuration does not
> allow files over 2Mb to be uploaded. To work around that you will need to modify your php.ini and restart the server.
> On WAMPserver left-click on the WAMP icon (the green W), click on **PHP**, **php.ini**. Find the line beginning with
> `upload_max_filesize`. Change it so that it reads:
>
> ```
> upload_max_filesize = 6M
> ```
>
> Save this file. Now, left-click on the WAMP icon, click on **Apache**, **Service**, **Restart Service** and you can
> now install the component. Editing the `php.ini` file should also work on all other servers, local and live alike.

If the installation did not work, please take a look at [our installation troubleshooting
instructions](https://www.akeeba.com/documentation/brs/troubleshooting.html).

#### <a id="after-installing"></a>After installing: SocialMagick does nothing until you save its Options

> [!IMPORTANT]
> A newly installed Akeeba SocialMagick **does not add any OpenGraph data to your site** until you save its Options at
> least once. This is intentional.

Until you save the component's Options, SocialMagick adds nothing to your site's pages: no OpenGraph image, title,
description, URL or site name, no X (Twitter) or Facebook tags, and no `og:` prefix on the page's `<html>` tag.

The reason is caching. Social media sites and messaging apps (Facebook, X, Apple Messages, Slack, Discord, and so on)
fetch a page's OpenGraph image the first time someone shares a link to it, then keep it in their cache, often for weeks.
You cannot make them forget it. If SocialMagick started generating images the moment you installed it, every page shared
before you had a chance to set it up would be stuck with an image made from the example template, one you never chose.

There is one exception. If you have already set SocialMagick options on a specific article, category, contact, or menu
item (the OpenGraph tab of its edit page), those options apply straight away, because they are an explicit choice you
made for that item. If you selected a Template there, that item also gets a generated OpenGraph image.

##### The notices you will see

While SocialMagick's Options have never been saved, it reminds you in two places:

* **The SocialMagick Templates page** (Components, SocialMagick) shows a yellow notice titled _SocialMagick is not
  active yet_. Users allowed to change SocialMagick's Options also see a **Configure SocialMagick** button.
* **Joomla's Post-installation Messages** (System, Post-installation Messages) show a message with the same title and a
  **Configure SocialMagick** button. If the page shows Joomla's own messages, select SocialMagick in the drop-down at the
  top.

##### How to handle them

1. Click **Configure SocialMagick** on either notice, or the **Options** button in the toolbar of the SocialMagick
   Templates page.
2. Review the options. At the very least, decide whether you want **Generate OpenGraph Images By Default**, choose
   the **Default Template** you want used for your pages, and review the **OpenGraph Tags** tab.
3. Click **Save** or **Save & Close**.

Saving the Options is what switches SocialMagick on, even if you did not change anything. Both notices disappear as
soon as you have done so.

If you only want OpenGraph data on a few items you have configured individually, you do not have to save the Options:
those items already work. In that case you can hide the post-installation message with its **Hide this message**
button; the notice on the Templates page stays until the Options are saved.

Updating SocialMagick does not change any of this. If you have saved its Options before, updating keeps your site working
as it did. If you never had, you will see the notices after the update.

#### <a id="installation-troubleshoot"></a>Troubleshooting the installation

Please note that extensions installation is performed by Joomla itself, not code that we have written ourselves. If you
have a problem installing a Joomla extension of ours the root cause is in Joomla! and the way some of its functions
work. While we don't offer support for generic installation issues, this page is meant to serve as a collection of the
troubleshooting steps we'd follow on any site when any extension doesn't install correctly.

## You get an error about the package not being uploaded to the server

The installation packages of our extensions are rather big, approaching 2Mb for the Professional versions. Many servers
have a maximum file upload size or a maximum POST request size which is too small – typically around 2MB – for our
software to install. The best solution is to ask your host to set the following in the server's php.ini:

```
upload_max_filesize = 10M
post_max_size = 10M
```

On most hosts you can place these lines in a file called `.user.ini` (not the leading dot) or `php.ini` in your site's
`administrator` directory.

If this is not possible, there's a good chance that the following lines in your `.htaccess` file may work on most
servers:

```
php_value upload_max_filesize 10M
php_value post_max_size 10M
```

There is also another alternative, but it won't work on all hosts: installation by URL. Please go to the Download
section of our site and select the software and version you want to download. Click on View All files. Next to the
"Download now" button for the installation package you will see a link called "DirectLink". Right click on it and select
"Copy link address" (the exact phrase depends on the browser, but it should have to do about copying the link or its
address / URL / location).

Now go to your site's back-end, Extensions, Extensions Manager and find the Install from URL tab. Replace the contents
of the "Install URL" field with the contents of your clipboard (the DirectLink URL you copied above) and click on the
"Install" button next to this textbox. As long as your server supports installing extensions from URL the installation
should go through.

If this still doesn't help please read on for further troubleshooting tips

## "Install path does not exist"

Joomla! requires the PHP Gzip and ZIP extensions to be installed. If either is not installed or if it's blocked then
Joomla! will be unable to install extensions. Unfortunately, a cascade of unhandled errors inside Joomla! itself will
cause it to come up with the unhelpful and disorienting "Install path does not exist" error message.

Solution: ask your host to enable the GZip and ZIP extensions in PHP. Furthermore, ask them to make sure that they are
not blocking the functionality of these extensions e.g. by using `disable_functions` or `disable_classes` in their
`php.ini` file.

Please note that we routinely see hosts disabling functions `zip_open`, `gzuncompress`, `gzdeflate` and `gzdecode` for
ostensible "security reasons". First of all Joomla! WILL NOT work properly when any of these functions is unavailable.
Moreover and despite what your host tells you, disabling these functions does not increase your site's security in any
conceivable way. If your host refuses to unblock these functions please take your site to a different host that
understands how server security really works.

## "Unable to write entry" or "Unable to create destination" error

This error message comes from Joomla! and it means that there is a file or directory permissions issue. Unfortunately
this message is very non-specific and provides no useful information for troubleshooting. This is something we reported
to Joomla in September 2017 and was fixed for the most part but internal issues in the way the extensions installer work
still prevent the correct path from being shown.

In the meantime, all you can do is ask your host to make sure that all folders and files on your site are writeable by
the user under which your site runs. This is not something you or us can do. Please do ask your host.

If this doesn't help it might mean that you have reached the file system capacity of your server. Please note that your
account on the server might have several limits:

* Maximum total size of files and database data. This is the most common limit, e.g. your host telling you that you can
  use 10G of space in total. Please remember that this includes your database data. Moreover, keep in mind that
  "unlimited" is a marketing term, not reality. Usually you get up to a certain size limit and you have to ask for more,
  explaining why.
* Maximum number of files. This is usually NOT advertised, documented or visible anywhere. Many hosts will only allow
  you up to a maximum number of files, e.g. 100,000. If you try to exceed that count the file is not created / replaced,
  as if the permissions were not adequate to write to it. Please note that most times the host engineers will call it
  "inode count" because that's technically what they are limiting on your hosting user account. Each inode is a
  filesystem index entry and each file and folder on your site consumes one inode (that's not very accurate but it's a
  well enough description to understand what an inode is).
* The physical disk size. All the aforementioned limits are great, but you cannot create files beyond the physical
  capacity of the disks on your server. Most modern hosts use virtualized, network attached storage to provide
  ever-expanding capacity on demand. However, some cheaper hosts and dedicated servers still have regular disks attached
  with finite storage limits.
* The block count. Please remember that computer permanent storage cannot be allocated with a single byte granularity.
  It is allocated in blocks, typically 4KB to 32KB each. Think of it as an apartment building where everyone gets the
  same size, four-bedroom apartment regardless of whether they are single or a family of seven with a dog and two cats.
  This means that small files, whose size is nominally under one block, will occupy at least one block. Your host counts
  the disk space usage by the number of blocks you occupy but hosting control panels report the aggregated nominal sizes
  of the files. It is possible for the hosting control panel to report free space when you have reached the block limit
  of your hosting account.
* Also remember that your hosting control panel does not report the limit information in real time. You may have already
  exceeded your limits but your control panel not having been updated with this information.

If you are not sure about these limits please ask your host.

## Upgrading from Core to Professional

In some cases we have seen that Joomla failed to copy all of the necessary files when upgrading from a Core to a
Professional release or when installing a major update that spans major versions (e.g. 1.x to 2.y). If you believe this
has happened to you please install our software twice in a row, without uninstalling it before or in between the
subsequent installations.

## Check your Joomla! and PHP version

We publish the compatibility of our software with Joomla! and PHP versions in the Compatibility page on our site. You
can find a link on this page at the bottom of every page of our site.

Please remember that the PHP version your site is using may be different from the PHP version your host reports in their
hosting control panel. If unsure, please refer to Joomla's System Information page. If you need to upgrade your PHP
version please consult your host. The exact method to do that varies by host.

## Checking your temporary directory

First, we will have to make sure that you are using a valid temporary directory. Many sites are configured to use the
system-wide (/tmp) directory or an invalid directory, causing installation problems.

You can change your temporary directory from your site's Global Configuration page. You need to enter the full
filesystem path to Joomla's `tmp` folder. This is typically something like `/home/mysite/public_html/tmp`. If unsure
please ask your host. This information is not visible from within your site's administrator using any Joomla-provided
feature and there is no way for us to know it.

## File ownership (Previously: Enable FTP)

Some shared servers run PHP as an Apache module. As a result PHP runs under the same user as Apache which is a different
user than the one your user account is owned and the one used when uploading files via FTP / SFTP. As a result you end
up with mixed ownership of your files, making it often impossible to install or update extensions.

Old Joomla versions (1.x, 2.x and 3.x) included a Global Configuration feature called “Enable FTP”. This feature would
make Joomla go through FTP to write to any file, therefore all your files would be owned by the same user, your hosting
account's user. However, this was a security issue since Joomla needed to store your FTP password in the clear. In most
cases that was also the hosting control panel password. In other words, any security mishap which would divulge Joomla's
configuration to an unauthorised user — even a simple misconfiguration of your site's permissions — could cause major
problems to your site. This feature has, therefore, been removed from Joomla 4.0 onwards.

If you find yourself on such a host it's a good time to move to a different, better set up host.

To give you a better idea, the PHP developers themselves have said that the PHP Apache module should not be used for
shared hosting scenarios. It's something only really meant to be used for single site servers with the assumption that
Apache is correctly configured for this use case. Solutions for PHP running as a different user for each site of a
shared hosting server have existed since the early 00's. If your host has still not gotten wind of these problems and
their respective solutions over a course of at least two decades they are probably unqualified to host any site, hence
the recommendation to move to a different host.

## Still problems?

If you still can't install our software and you are receiving messages regarding unwritable directories, inability to
move files or other similar file system related error messages you can ask for our support but you already read what
we're going to try. At best you can expect us to find out the most likely root cause and tell you what you have to ask
your host to do to fix it.
