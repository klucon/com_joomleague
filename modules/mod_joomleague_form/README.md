# JoomLeague Participant Form

Module for Joomla 6.1+ / PHP 8.3+ with compatible JoomLeague 6.2 services.
Included in the default JoomLeague development package, after the component.
This source change does not imply a published release or marketplace listing.

## Behaviour

Select a project and its participant (team, person or group), optionally a stage.
The module displays 1-20 eligible completed, dated head-to-head matches, with a
configurable home/away filter and chronological or reverse chronological order.
Cancelled, future, unpublished, inaccessible and undetermined results are omitted.
Classification/race formats have no fabricated win/draw/loss interpretation.

Each indicator retains its actual match ID. Links use the native Joomla router
and open that match's report. Pointer hover or keyboard focus opens a score and
opponents preview; Escape dismisses it. The preview stays open when the pointer
moves onto it. Touch activation follows report links directly, not on a second tap.
With links disabled, preview controls become buttons; without previews they are
noninteractive labels. Multiple module instances are independent.

## Data And Security

- Native ProgrammeReader performs publication, project/stage/entry and visitor
  access filtering before a match is used. Both participants must be visible.
- StandingsReader supplies the project's outcome source and included statuses.
- MatchResultRepository provides exact stored root values and participant status.
- StandingsCalculator executes an outcome-count-only projection; no score
  comparison or sport-specific scoring rules are reimplemented in this module.
- Numeric outcomes use the same exact decimal kernel as standings. Explicit
  participant statuses are respected where the profile selects that source.
  Penalty/shootout displays do not silently change the configured outcome source.
- No tables, sports writes, imports, uploads, custom public endpoints or schema
  migrations. Installation/uninstallation is native Joomla extension management.
- Names, headings, attributes and scores are escaped. Colours accept only #RRGGBB.
  Visitor-facing failures are translated and do not expose SQL or exception details.

The existing programme API reads the selected participant's project history before
the requested results are selected. Very large histories should be profiled before
publication; this preview does not claim a constant-cost paginated read API.

## Settings

The manifest exposes source project, participant, stage, count, home/away scope,
ordering, optional heading and context, orientation, symbol size/shape, short/full
translated labels, order caption, legend, report links, empty states, preview
enablement, date format/content, competition/stage/decider content, six optional
foreground/background colours, native layout overrides and Joomla caching.
Caching defaults to disabled for fresh results. Custom colours must retain contrast.
Home/away refer to the first/second participant slot for non-team sports.

The 1-20 result bound, 32-64 px size bound, input allow lists and installer
requirements are deliberate safety limits, not club-specific business constants.

## Languages

English is the only language declared and shipped in the base module ZIP.
Czech source is maintained separately; the preview builder also produces a
separate Czech translation ZIP. All visible labels, abbreviations, messages,
accessible names and settings descriptions use language keys. Joomla language
overrides may change abbreviations without modifying PHP or JavaScript.
Further translations belong in https://translate.joomleague.eu/.
This preview does not silently change Weblate, language feeds or scheduled jobs.

## Build And Test

From the component source root:

```sh
php tests/Unit/verify-form-module.php
php tools/build-form-module.php
```

Output: `dist/form-preview/`, with separate base/translation archives and SHA-256.
The default release builder also includes the base module in the full package.
Disposable integration/browser tests are in `tools/test-form-module.mjs` and
require the documented local Joomla test infrastructure; never run fixture writes
against a real website.

Full-package updates distribute the module with JoomLeague. The standalone preview
builder remains available for development; it does not publish an update feed.
Further language pipeline integration must be verified before claiming translations
are published through the shared update service.

## Licence

GNU General Public License version 2 or later. See `LICENSE.txt`.
