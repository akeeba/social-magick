/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

((window, document) =>
{
    const onSocialMagickSampleClick = (e) =>
    {
        const elTarget      = e.currentTarget;
        const sampleKey     = elTarget.dataset.samplekey;
        const sampleOptions = Joomla.getOptions("socialmagick_preview_samples");

        document.getElementById("socialMagicSampleDescription").innerText =
            Joomla.Text._("COM_SOCIALMAGICK_TEMPLATE_LBL_SAMPLE_IMAGE_OPT_" + sampleKey.toUpperCase());

        const elCredits = document.getElementById("socialMagicSampleCredits");
        elCredits.setAttribute("href", sampleOptions[sampleKey].source);
        elCredits.innerText = sampleOptions[sampleKey].credits;

        document.getElementById("socialMagicSampleWidth").innerText  = sampleOptions[sampleKey].width;
        document.getElementById("socialMagicSampleHeight").innerText = sampleOptions[sampleKey].height;
    };

    const onSocialMagickRegenerateTemplatePreview = async (e) =>
    {
        e.preventDefault();

        const formData = new FormData(document.forms["adminForm"]);
        const elImage = document.getElementById("socialmagic_preview_img");
        const elBtn = document.getElementById("socialmagic_preview_link");

        elImage.src = '../media/com_socialmagick/images/loading.svg';
        elBtn.setAttribute("href", '#');
        elBtn.classList.add('disabled');

        formData.set('task', 'regeneratePreview');

        // Joomla's showon may disable fields when their show conditions are not met, preventing them from
        // being included in FormData. Explicitly include any jform field values that are missing, so that
        // face detection parameters (image-anchor, image_object_size, image_object_padding) and other
        // conditionally-visible fields are always reflected in the cache key.
        document.forms["adminForm"].querySelectorAll('input[name^="jform["], select[name^="jform["], textarea[name^="jform["]').forEach((el) =>
        {
            if (el.name && !formData.has(el.name) && el.type !== 'radio' && el.type !== 'checkbox')
            {
                formData.set(el.name, el.value);
            }
        });

        // Store preview values in localStorage
        window.localStorage.setItem("socialmagick_preview_image", formData.get("preview[sampleImage]"));
        window.localStorage.setItem("socialmagick_preview_text", formData.get("preview[text]"));
        window.localStorage.setItem(
            "socialmagick_preview_textdebug",
            document.getElementById("socialMagickPreviewTextDebug").checked ? "1" : "0"
        );


        const response = await fetch(
            "index.php?option=com_socialmagick&view=templates&task=regeneratePreview&format=json",
            {
                method: "POST",
                body:   formData,
            }
        )

        if (!response.ok)
        {
            Joomla.renderMessages({
                error: [Joomla.Text._("COM_SOCIALMAGICK_TEMPLATE_ERR_REGEN_NETWORK") + response.statusText]
            })
        }

        var data = {};

        try
        {
            data = await response.json();
        }
        catch (err)
        {
            data = {};

            Joomla.renderMessages({
                error: [err.message]
            })
        }

        if (data?.image)
        {
            elImage.src = data.image;
            elBtn.setAttribute("href", data.image);
            elBtn.classList.remove('disabled');
        }
        else
        {
            elImage.src = '../media/com_socialmagick/images/nope.svg';
        }
    };

    // Initialisation
    [].slice.call(document.querySelectorAll(".socialMagickPreviewSample")).forEach((el) =>
    {
        el.addEventListener("click", onSocialMagickSampleClick);
    });

    document.getElementById('socialmagic_preview_refresh')?.addEventListener('click', onSocialMagickRegenerateTemplatePreview);

    // Load stored preview values
    const storedImage = window.localStorage.getItem("socialmagick_preview_image");
    const storedText  = window.localStorage.getItem("socialmagick_preview_text");
    const storedTextDebug  = window.localStorage.getItem("socialmagick_preview_textdebug");

    if (storedImage)
    {
        document.querySelectorAll("[id^=\"socialMagickPreviewSample\"]")?.forEach((el) =>
        {
            el.checked = (el.value === storedImage);
        });
    }

    if (storedText && storedText !== '')
    {
        document.getElementById('socialMagickPreviewText').value = storedText;
    }

    if (storedTextDebug === '1' || storedTextDebug === '0')
    {
        document.getElementById('socialMagickPreviewTextDebug').checked = (storedTextDebug === '1');
    }

    // Apply the preview
    document.getElementById("socialmagic_preview_refresh")?.click();
})(window, document);
