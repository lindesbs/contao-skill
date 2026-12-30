# Traps between 5.7 and 6.0

What works in one version and breaks in the other. Needed as soon as a bundle supports 6.0; the
workarounds for both versions can go once it drops 5.7. What is simply gone is in [breaking-changes.md](breaking-changes.md), what never belongs in a bundle in
[no-gos.md](no-gos.md).

**Tested** means executed in installations of 5.7.20 and 6.0.10 (2026-12-29). The rest comes from the core source of these
versions.

| No-go | What happens | Instead |
|---|---|---|
| Accepting `===` from ECS unread | The rule set turns `$page->published == 1` into `1 === $page->published`. **Tested:** the model returns `true`, a DBAL row returns `1`, so the condition is never met on the model | `if ($page->published)`. Review every new `===` and every `in_array(…, true)` on database values |
| ECS or Rector on `contao/` or `src/Resources/contao/` | Rewrites DCA and language files, including the comparisons above. The core forbids it for its own `contao/` directories | Limit both to `src/` and `tests/` and skip `src/Resources/contao` |
| Twig templates in subfolders without `.twig-root` | **Tested:** not found in 5.7 or 6.0, although the docs say 6 no longer needs the file | Empty `.twig-root` file in the bundle's `contao/templates` |
| Editor data in a template outside `@Contao/…` | **Tested:** 5.7 double-encodes there, `(` appears as `&#40;` | Put the template in `contao/templates` and render it as `@Contao/…` |
| `Input::get()` or `Input::post()` passed to Twig | **Tested:** still encoded in 6.0, Twig encodes it again | Symfony request, but see the next row before storing the value; `Input::get()` only for `auto_item` |
| Storing a value from the Symfony request as it is | **Tested:** the request returns raw HTML. 5.7 expects encoded values in the database and prints them unescaped in `.html5` templates and back end lists, so a visitor's `<img onerror=…>` runs there. `Input::post()` is no way out, it also encodes in 6.0 | `class_exists(RecordLabel::class) ? $raw : Input::encodeInput($raw, InputEncodingMode::encodeAll)`; `RecordLabel` only exists from 6.0 on, where the database holds raw values |
| `Input::get('auto_item')` in code that runs on every page | Marks the parameter as used, so wrong URLs no longer give a 404 | `Input::get('auto_item', false, true)` |
| `contao_figure()` in Twig | **Tested:** throws in 6.0.10. Its default template `@ContaoCore/Image/Studio/figure.html.twig` is gone, although the function is only marked as deprecated | `figure()` with `@Contao/component/_figure.html.twig` |
| HTML as a string from `label_callback` | 6.0 encodes it. `RecordLabel`, the replacement named in `UPGRADE.md`, does not exist in 5.7 | `class_exists(RecordLabel::class) ? RecordLabel::fromHtml($html) : $html`, declared as returning `object` or `string`. With `RecordLabel` as the return type PHPStan fails in 5.7 |
| Relying on `null` or loose types in models | **Tested:** in 6.0 unset fields return their default value and `$model->id = 'abc'` throws | Check for empty instead of `null`, assign the column's type |
| `header()`, `echo` or `exit` in a controller, hook or callback | 6.0 no longer merges native headers into the response | Return a `Response`, or `throw new ResponseException($response)` where that is not possible |
| Comparing version numbers | Says nothing about the feature you need; the `VERSION` constant is gone | `class_exists()`, `method_exists()` |
