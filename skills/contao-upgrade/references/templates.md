# Templates

Checked in installations of 5.7.20 and 6.0.10 (2026-12-29).

Contao 6.0 only knows Twig. For bundles that support both 5.7 and 6.0:

- Replace `.html5` with a `.html.twig` of the same name. Keep the `.html.twig` extension even for
  plain-text output: if a user still has an `.html5` override of the same name in 5.7, a
  `.txt.twig` makes Contao throw "incompatible types" when rendering any template at all.
  `cache:clear` does not report this, `debug:contao-twig <name>` does.
- For non-HTML output (vCard, CSV, mail text) use `{% autoescape false %}` and handle the encoding
  in PHP at the point of output.
- `FrontendTemplate` is deprecated, but it works in both versions and keeps users' own `.html5`
  templates alive in 5.7. A direct `$twig->render()` does not.
- PHP swallows the line break right after `?>`, Twig does not swallow the one after `}}`. Blank
  lines that only compensated for this can go.

## New templates

- Partial templates start with an underscore (`component/_foo.html.twig`). New element and module
  templates extend `@Contao/content_element/_base.html.twig` or `@Contao/frontend_module/_base.html.twig`.
