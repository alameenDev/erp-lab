# CBC visual report

Device-generated CBC reports now use the supplied visual layout in the shared medical-report print renderer: a WBC/RBC/HGB/PLT interval summary, white-cell/red-cell/platelet sections, alternating rows and a separate arrow flag column. This applies to existing saved `bridge_cbc` reports as well as new ones, including tests inside groups and packages. Other custom templates are not identified by their name and are left unchanged.

The saved HTML is sanitized, decorated with existing previous-result cells, restyled and then passed through the existing field-visibility rules. No API calls, AI generation, stored-result edits, unit conversion or reference-range substitutions are involved. The original precision and component names are retained. BM850, NP-21H and DxH component codes are arranged by family; unknown extra fields remain visible in an additional section. Aliases affect ordering only, never history matching.

`↑` means above the explicit saved range; `↓` means below it. Inclusive intervals and strict/inclusive one-sided inequalities are supported. Empty, qualified, nonnumeric or ambiguous values/ranges are not classified. The dash is explained as within range or unclassified; tooltips/accessibility labels distinguish these states. Summary markers require an unambiguous two-sided interval; they are not analyzer histograms. Hiding reference ranges also hides the graphical summary. Existing unit/range/history/comment/status settings continue to apply.

The same composed A4 pages feed standard/fast/native print and PDF. Monochrome uses grayscale report content while the existing letterhead composition remains separate. Each cell family is kept together where page capacity permits; long tables continue without dropping rows. Page count still depends on header size, margins, font settings, previous results and comments. The default classic 22-parameter synthetic fixture fits on one page, while larger layouts can use more pages.

The patient-header raster boundary now rounds down rather than up so that the first body pixel cannot accidentally repeat as part of the patient header on continuation/history pages.

## Validation

```sh
cd frontend
node --test tests/cbc-visual-report.test.mjs tests/cbc-result-history.test.mjs tests/medical-report-pages.test.mjs tests/medical-report-output.test.mjs
npm run dev -- --host 127.0.0.1 --port 5173
# In another terminal, with Playwright Chromium installed:
node tests/cbc-visual-report.browser.mjs
node tests/report-cbc-history.browser.mjs
node tests/report-field-visibility.browser.mjs
node tests/fast-report-print.browser.mjs
node tests/report-keep-together.browser.mjs
npm run build
```

Browser fixtures contain synthetic records only. Screenshots are generated under `frontend/test-results/cbc-visual` and uploaded by the report-rendering CI workflow. Deployment requires rebuilding/publishing the frontend; no migration or device-bridge change is needed.

## One-page fit (2026-12-10)

A device CBC always starts its own sheet. If the whole CBC section — title, graphical summary, results, inline previous results, notes and comments — is taller than the space below the patient header, the renderer now shrinks it uniformly so it stays on that one sheet and is never split. A CBC that already fits keeps its normal size.

The section is laid out wider by 1/scale, rasterized at scale × the normal resolution and placed back as one full-width image on the capture copy only. The visible report, saved HTML, values, units and ranges are unchanged; print, fast print, PDF and WhatsApp use the same pages. Monochrome and the modern/classic templates are supported.

To keep text readable the scale never goes below 40% (`CBC_FIT_MIN_SCALE`). An extreme report beyond that limit continues onto the next sheet with nothing dropped. The separate-page previous-results section is not part of the fit.

Validation: `node tests/cbc-single-page.browser.mjs` (normal size kept; 32-parameter CBC with history and a long comment fits one sheet; modern monochrome with history fits one sheet; floor behaviour).
