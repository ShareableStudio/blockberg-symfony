# blockberg/symfony

The Gutenberg block editor for Symfony. A form type turns a field into the block editor, a Twig filter renders
the saved content, and a ready-made controller stores media uploads in a public directory.

Content is stored as serialized block HTML (the format WordPress uses) in a normal text column. The editor ships
inside this bundle: you never need Node.

## Requirements

- PHP 8.4 - 8.6 (8.4.1 or newer)
- Symfony 8, with FrameworkBundle and TwigBundle
- SecurityBundle for the default upload access check (see [Media uploads](#media-uploads))

## Installation

```
composer require blockberg/symfony
```

Register the bundle if Flex did not (`config/bundles.php`):

```php
Blockberg\Symfony\BlockbergBundle::class => ['all' => true],
```

Import the upload route (`config/routes/blockberg.yaml`):

```yaml
blockberg:
    resource: '@BlockbergBundle/config/routes.php'
```

Install the editor files into `public/bundles/blockberg` (Flex runs this after every `composer install`):

```
php bin/console assets:install public
```

## The form type

```php
use Blockberg\Symfony\Form\BlockbergType;

$builder->add('content', BlockbergType::class, [
    'editor_options' => ['blocks' => ['core/paragraph', 'core/heading', 'core/image']],
]);
```

`BlockbergType` is a textarea (its parent is `TextareaType`) holding the serialized blocks, and the bundle's form
theme (registered in `twig.form_themes` for you) starts `Blockberg.init()` on it. `{{ form_row(form.content) }}`
is all a template needs. The editor's stylesheet and script are printed once per page, before the first field.

The submitted value is the markup exactly as the editor serialized it: the type sets `trim` to `false`. Line
endings are LF (Symfony turns the CRLF browsers send into LF, as WordPress does). It renders no `required`
attribute, since the textarea is hidden behind the editor.

The theme works next to Symfony's Bootstrap and Tailwind form themes: they style the label and row, the editor
keeps its own look.

### Init options

The options passed to `Blockberg.init()` are, later winning:

1. the type's defaults: `uploadUrl` (the `blockberg_media` route, when it is imported), `csrf`
   (`{ header: 'X-CSRF-Token', token }`, token id `blockberg_media`, when CSRF protection is on), `locale` (the
   request locale), `maxUploadSize` and `allowedMimeTypes` (from the `media` configuration)
2. the bundle's `editor` configuration
3. the field's `editor_options`

The full list of options is in the editor's README (`@blockberg/editor`).

## Showing content

```twig
<link rel="stylesheet" href="{{ asset('bundles/blockberg/frontend.css') }}">

{{ post.content|blockberg_render }}
```

`blockberg_render` renders the markup with Blockberg's core renderer inside a `<div class="blockberg-content">`
and is marked HTML-safe. Empty content renders as an empty string. `frontend.css` (and `frontend-rtl.css`) styles
only `.blockberg-content`, so it does not touch the rest of your page. For a right-to-left language link
`frontend-rtl.css` instead; the form field picks `blockberg-rtl.css` by itself (config `rtl`).

There is no Doctrine type: the content is a plain `text` column, and the filter renders it.

## Media uploads

The editor sends files to `POST /blockberg/media` (route `blockberg_media`; move it with a `prefix` on the
import). The controller:

1. checks the `media.access` security attribute: `IS_AUTHENTICATED` by default, so only logged-in users can
   upload. With SecurityBundle not enabled, set `media.access: null`, or every upload fails with a
   `LogicException` naming the option
2. checks the `X-CSRF-Token` header against Symfony's CSRF token manager. When the app has CSRF protection off
   (`framework.csrf_protection: false`), it accepts only requests whose `Origin` (or `Referer`) is the app's
   own scheme, host and port. The route must be behind the firewall of your admin pages so the session is
   shared (see [Firewall and access control](#firewall-and-access-control))
3. validates the file with Blockberg's core validator (type, size, image dimensions)
4. stores it in `media.directory` (default `%kernel.project_dir%/public/uploads/blockberg`) at
   `{year}/{month}/{hash}.{ext}`, served at `media.url_prefix`

It answers the stored item as JSON, or `{"error": "…"}` with 403, 422 or 500. Storage failures are logged. What is left to your
app: [docs/upload-safety.md](https://github.com/ShareableStudio/blockberg/blob/v1.3.1/docs/upload-safety.md).

### Firewall and access control

The upload runs with the session of the page that shows the editor: the user must be logged in on the same
firewall, and the CSRF token lives in that session. When your admin pages are under a path-limited firewall,
move the route under it and require the same role:

```yaml
# config/routes/blockberg.yaml
blockberg:
    resource: '@BlockbergBundle/config/routes.php'
    prefix: /admin
```

```yaml
# config/packages/security.yaml
security:
    firewalls:
        admin:
            pattern: ^/admin
            # … your login
    access_control:
        - { path: ^/admin, roles: ROLE_ADMIN }
```

```yaml
# config/packages/blockberg.yaml
blockberg:
    media:
        access: ROLE_ADMIN   # the same role as the pages with the editor
```

Symptoms of a mismatch: uploads answer 403 although the user is logged in (route outside the firewall, or a
`stateless: true` firewall without a session).

To store files elsewhere (Flysystem, S3 …), implement `Blockberg\Core\Media\MediaStorageInterface` and alias it:

```yaml
services:
    Blockberg\Core\Media\MediaStorageInterface: '@App\Media\MyStorage'
```

## Configuration

`config/packages/blockberg.yaml`, every key optional (`php bin/console config:dump-reference blockberg`):

```yaml
blockberg:
    media:
        directory: '%kernel.project_dir%/public/uploads/blockberg'
        url_prefix: /uploads/blockberg
        access: IS_AUTHENTICATED       # a security attribute, or null to allow everyone
        max_upload_size: 10485760      # bytes
        allowed_mime_types: [image/jpeg, image/png, image/gif, image/webp]
        max_width: 10000               # pixels; null for no limit
        max_height: 10000
    sanitizer: null                    # service id of a SanitizerInterface, see Output safety
    rtl: null                          # RTL editor stylesheet: null follows the request locale; true/false force it
    editor: {}                         # default Blockberg.init() options for every field
```

## Media library

With [Blockberg Media](https://github.com/ShareableStudio/blockberg-media) installed (`composer require
blockberg/media-symfony`), the image and gallery blocks can choose from the files that are already there:

```yaml
# config/packages/blockberg.yaml
blockberg:
    editor:
        mediaLibrary: /blockberg-media
```

The value is the address of the library; add your prefix if you moved it.

## Blockberg Floes

Blocks of your own, for the editor and the page. A service that implements one of the Floe interfaces is
found by itself; without autoconfiguration, tag it `blockberg.floe`. See
[docs/floes.md](https://github.com/ShareableStudio/blockberg/blob/v1.3.1/docs/floes.md).

## Output safety

Rendering outputs the saved HTML exactly as stored, like WordPress does for its administrators. That is fine
when only trusted people (your own admins) write content. If less trusted users can save content, anyone who can
submit the form can store `<script>` or `onerror` attributes that every visitor then receives. In that case set
`sanitizer` to the id of a service implementing `Blockberg\Core\Renderer\SanitizerInterface`; it runs in
`blockberg_render`.

With `symfony/html-sanitizer` installed, the bundle's `HtmlSanitizerSanitizer` adapts one of your sanitizers:

```yaml
framework:
    html_sanitizer:
        sanitizers:
            app.content_sanitizer:
                allow_safe_elements: true
                allow_elements:
                    button: [type]
                allow_attributes:
                    class: '*'
                allow_relative_links: true
                allow_relative_medias: true
                max_input_length: -1

services:
    app.blockberg_sanitizer:
        class: Blockberg\Symfony\Sanitizer\HtmlSanitizerSanitizer
        arguments: ['@html_sanitizer.sanitizer.app.content_sanitizer']

blockberg:
    sanitizer: app.blockberg_sanitizer
```

See [docs/output-safety.md](https://github.com/ShareableStudio/blockberg/blob/v1.3.1/docs/output-safety.md).

## Example app

`examples/symfony` is a demo app using this bundle: `make symfony-example-setup` once, then
`make symfony-example`, and open http://localhost:8100.

## Licence

The PHP code of this bundle is MIT. The editor files in `public/` (`blockberg.min.js`, `blockberg-*.min.js`, `blockberg.css`,
`frontend.css`, ...) contain `@wordpress/*` code and are distributed under GPL-2.0-or-later.
