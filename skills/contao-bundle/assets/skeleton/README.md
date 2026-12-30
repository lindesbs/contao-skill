# Acme Example

%description%

## Requirements

- PHP 8.3 or newer
- Contao 5.7 or 6.0

## Installation

Install the bundle with the Contao Manager, or on the command line:

```bash
composer require acme/example-bundle
```
<!-- @if table -->

Then update the database in the Contao Manager, or with `php vendor/bin/contao-console contao:migrate`.
<!-- @endif -->

## Usage
<!-- @if twig -->

The Twig filter `acme_example_reading_time` returns the minutes it takes to read a text:

```twig
{{ text|acme_example_reading_time }} min
```
<!-- @endif -->
<!-- @if element -->

### Content element "Text with reading time"

Type `acme_example_text`, template `content_element/acme_example_text`.

| Variable | Content |
|---|---|
| `text` | The text from the editor |
| `minutes` | Reading time in minutes, `0` if there is no text |
<!-- @endif -->
<!-- @if module -->

### Front end module "Reading time of the page"

Shows how long it takes to read the texts of the current page. Type `acme_example_reading_time`, template
`frontend_module/acme_example_reading_time`. Without a text the module is empty.

| Variable | Content |
|---|---|
| `minutes` | Reading time in minutes |
<!-- @endif -->
<!-- @if table -->

### Back end module "Items"

In the group "Content" you manage the items, stored in the table `tl_acme_example_item`. Give editors access in
their user group.
<!-- @endif -->
<!-- @if api -->

### API

Set `api_token` first, see below. Without a token every request is denied.

```bash
curl https://example.com/api/acme-example/reading-time \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"text":"Hello world"}'
```

| Status | Answer |
|---|---|
| 200 | `{"minutes":1}` |
| 400 | The request is not a JSON object with the string `text` |
| 401 | The token is missing or wrong |
| 413 | The request is larger than 1 MB |
<!-- @endif -->
<!-- @if client -->

### Feed

`php vendor/bin/contao-console acme-example:feed` shows the entries of a [JSON feed](https://www.jsonfeed.org). Set its
address in `feed_url`, see below.
<!-- @endif -->
<!-- @if import -->

`php vendor/bin/contao-console acme-example:import` adds new entries as unpublished items. Entries whose address is already
stored are skipped, so you can run it as often as you like.
<!-- @endif -->
<!-- @if text|client -->

## Configuration

In `config/config.yaml`:

```yaml
acme_example:
    # @if text
    words_per_minute: 200
    # @endif
    # @if api
    api_token: '%env(ACME_EXAMPLE_API_TOKEN)%'
    # @endif
    # @if client
    feed_url: 'https://example.com/feed.json'
    # @endif
```
<!-- @endif -->

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).
