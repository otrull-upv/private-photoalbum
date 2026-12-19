# Private Album (WordPress Plugin)

A scrapbook-style album. Each contributor enters through a **personal
link** (no account required), creates their page (photos with cropping
and rotation, frames, filters, comments, free-form text, and
background), and submits it for review. You approve it. The album is
visible only to the **recipient** (using their WordPress account), the
contributors, and the administrators.

## Installation

1.  Go to *Plugins → Add New → Upload Plugin* → select
    `album-privado.zip` → Activate.
2.  When activated, two pages are created:
    -   **Album -- my page** (`[album_privado_editor]`): where
        contributors work.
    -   **Album** (`[album_privado]`): the album itself.

    You can rename or move these pages, or use other pages with those
    shortcodes (change this under *Private Album → Settings*). Remove
    them from the site's menu if you do not want them to appear there.
3.  Go to *Private Album → Settings*: set the title, **recipient**
    (first create their WordPress user account with the «Subscriber»
    role), notification email, and maximum number of pages per
    contributor.
4.  Go to *Private Album → Backgrounds*: upload the background catalogue
    (landscape, 3:2, approx. 1800 × 1200 px).
5.  Go to *Private Album → Contributors*: add each person and copy their
    link (or click «Send link» if you have entered their email address).

## Cover and viewer

Under *Settings → Album cover*, choose the style:

-   **Automatic collage** (default): up to 7 photos from published
    pages, selected at random each time, arranged around a card
    containing the title and dedication.
-   **Custom image**: upload an image (preferably landscape, approx.
    2400 × 1600 px); the title is displayed over it.
-   **Paper**: title and dedication only, with a classic frame.

The cover does not display names. In the viewer, next to the buttons,
you will see «Page 3 of 12 · ✍️ Laura». If you uncheck *Page author*,
only «Page 3 of 12» is shown (the names are not even sent to the
browser).

## Sections and section covers

Under *Private Album → Organize*:

-   **Add section** and give it a name. Reorder sections using ↑ ↓ or by
    dragging the ⠿ handle.
-   Choose an **intermediate cover** for each section:
    -   *Title and text*: displayed on paper with a frame.
    -   *Custom image*: upload an image, with the title and text
        displayed over it.
    -   *Design in the editor*: click «✏️ Design cover» and create it
        using the same scrapbook editor as contributors (photos, text,
        backgrounds). It is saved automatically.
-   **Arrange pages**: drag them between sections or within a section,
    or use the drop-down menu and the ← → arrows (useful on tablets or
    phones). Click **Save organization**.
-   Pages you approve are placed in «Unsectioned», which appears at the
    end of the album without a cover. Empty sections are not displayed.

In the viewer, each section begins with its cover. The bottom bar shows
the section and page («The family · Page 3 of 12 · ✍️ Laura»), and a
drop-down menu lets you jump to any section.

## Editing as an administrator

*Private Album → Pages* displays all pages from all contributors. Click
**✏️ Edit** to open any page in the same editor; anything you save is
published directly (new photos are assigned to the page owner). There is
also an «✏️ Edit» link on each page under *Organize*. If, as an
administrator, you visit the website's editor page without using a
contributor link, you will be redirected here.

## Spellcheck

Using LanguageTool (spelling, accents, agreement, and punctuation):

-   **One page**: click «🔤 Check spelling» on each page awaiting review
    and on each already published page (*Review*).
-   **Entire album**: click «🔤 Check spelling across the entire album»
    at the top of *Review*. It checks published and pending pages,
    section covers (title, text, and design), the title, dedication, and
    welcome message. It works in batches, with a progress bar, and
    groups alerts by page with a link to open each one.
-   Click a suggestion to correct and save it immediately. On a
    published page, the album version is corrected (and the draft too,
    if it contains the same text); on a pending page, the draft is
    corrected. «Ignore» dismisses the alert.
-   Only text is sent to the server under *Settings →
    Spellchecker*---never photos (by default, the free public service is
    used; if it requests a pause, the check waits and resumes
    automatically).

## Bulk review

Under *Review*, select the pending pages (or «Select all») and click
«Approve selected». If a contributor changes a page while you are
reviewing it, that page will not be approved and a notification will be
displayed.

## Pages: limits and splitting

-   **Limit per contributor**: under *Contributors → Edit*, set the
    maximum number of pages for each person. If left blank, the general
    limit under *Settings* applies. The list shows «used / maximum».
-   **＋ Page**: this option is always visible in the editor. Once the
    limit is reached, it is disabled and an explanation is displayed,
    along with the «x of y» counter.
-   **＋ New page** (administrator): under *Pages*, next to each
    contributor's name, subject to their limit.
-   **✂️ Split page**: select which photos and text should be moved to a
    new page. The new page is created immediately afterwards (with the
    same background, section, and position in the album), subject to the
    limit. For contributors, both pages remain drafts; for
    administrators, they are published directly.

## Backgrounds

*Private Album → Backgrounds* displays the catalogue and the backgrounds
uploaded by each contributor (including those used for section covers),
together with the number of pages using each one. Only unused
backgrounds can be deleted, either individually or all unused uploads at
once (this button does not affect the catalogue).

## Viewer: slideshow and music

-   **Controls**: large arrows on either side of the page (shown on
    mouse hover; on mobile, swipe), a bottom bar with previous/next, a
    progress bar, section navigation, and full-screen mode. Keyboard
    shortcuts: ← → to turn pages, space to start the slideshow, M for
    music.
-   **Slideshow** (▶ Play): automatically turns the pages; the gold line
    at the top indicates the time. Set the number of seconds per page
    under *Settings*.
-   **Music**: under *Settings → Viewer*, upload one or more tracks
    (MP3, M4A, AAC, or OGG). They play in sequence and loop when the
    album is opened (browsers do not allow playback before the first
    user interaction). Each person can mute the music using the ♪
    button, and the browser remembers their choice. Music is also
    included in the offline album and the backup. Only use music that
    you are allowed to share.

## Copying and pasting in the editor

Select a photo or text and click **Copy** (or Ctrl/⌘+C), switch pages,
and click **📋 Paste** (or Ctrl/⌘+V). You can also **Copy entire page**,
**Duplicate** (Ctrl/⌘+D), and cut (Ctrl/⌘+X). Copied content is retained
even after reloading the page. Each contributor has their own clipboard;
the administrator has one shared clipboard for all the pages and covers
they edit. When photos belonging to another person are pasted, the
plugin creates a separate copy for the destination page.

## Export and backup

Under *Private Album → Export*:

-   **PDF**: the published album (cover, section covers, and pages) as a
    30 × 20 cm photo book, landscape A4, or screen size, in high,
    medium, or print quality. It is generated in your browser.
-   **JPG of each page (.zip)**: one image per page, as required by
    photo-book services.
-   **Offline album (.zip)**: the viewer and all photos. Open
    `index.html` by double-clicking it; no internet connection or
    WordPress installation is required.
-   **Backup (.zip)**: everything (contributors and their links, drafts
    and published pages, sections, backgrounds, photos, and settings).
-   **Restore**: replaces the entire album with the contents of a
    backup. The upload is performed in 2 MB chunks, so the server's
    upload-size limit does not affect it. Contributors' links continue
    to work.

## Importing pre-designed pages

Under *Organize → 📦 Import pages from ZIP packages*, you can upload
several packages at once (.zip files, one page per package, containing
`page.json` and its images). The pages are imported as published pages,
under the specified author's name (the person is created as a
contributor if they do not already exist, and can edit the page using
their link) and in the specified section (which is created if it does
not exist). If you import the same package again, the page is replaced
rather than duplicated. Each package is uploaded separately, so only the
server's per-file upload-size limit applies (displayed on screen).

## Workflow

-   The contributor opens their link, creates their page (which is saved
    automatically), and clicks **Submit for review**. You receive an
    email.
-   Under *Private Album → Review*, you see the new version alongside
    the published version. Click **Approve and publish** or **Return**
    with a comment (the contributor receives it by email if they have
    provided an email address).
-   If a contributor edits an already published page, the album
    continues to display the approved version until you approve the new
    one. If they change a page while you are reviewing it, approval is
    blocked and you are notified.
-   **Deactivate** a link to prevent the contributor from editing or
    viewing the album; their published pages remain. **New link**
    invalidates the previous one. **Delete** removes their pages and
    photos.
-   The recipient opens the **Album** page using their WordPress
    account. If they are not logged in, they will be asked to sign in.

## Photo privacy

Photos are not stored in the media library. They are saved in
`wp-content/uploads/album-privado-XXXX/` (with a random folder name),
using random file names. They are reprocessed on upload (EXIF data,
including GPS location, is removed, and image dimensions are limited to
2400 px). Photos are served only through WordPress, which checks who is
requesting them.

-   **Apache / LiteSpeed** (most hosting providers): the folder is
    blocked using `.htaccess`.

-   **Nginx**: `.htaccess` rules do not apply. Random file names make
    the photos difficult to guess, but to block the folder completely,
    add the following to the server configuration:

    ``` nginx
    location ~* /wp-content/uploads/album-privado- { deny all; return 404; }
    ```

Album pages are marked as *do not cache* and *noindex*. If you use a
caching plugin that does not respect `DONOTCACHEPAGE`, manually exclude
these two pages.

## Requirements

WordPress 6.0+, PHP 7.4+ with GD or Imagick (standard installations).
Works on mobile devices (dragging, rotating, and scaling using handles).

## Uninstallation

By default, uninstalling the plugin **does not** delete photos or data.
To delete everything, tick the checkbox under *Settings* before
uninstalling.

## Credits

Fabric.js 5.3.0 and Cropper.js 1.6.2 (MIT), Caveat and Playfair Display
fonts (OFL), all bundled with the plugin: nothing is loaded from
external servers.

##Author
Oscar Trull.
