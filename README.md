# Taxonomy Matrix Views Field & Filter

Provides a Views field plugin and a Views filter plugin for building a
**matrix table**: rows are nodes, and each column represents a first-level
(top-level) taxonomy term. A node counts as "true" for a column if it
references that top-level term *or any of its descendants*.

## What's included

```
views_term_matrix_field/
├── views_term_matrix_field.info.yml
├── views_term_matrix_field.views.inc
├── README.md
└── src/
    ├── TopLevelTermTrait.php
    └── Plugin/
        └── views/
            ├── field/
            │   └── TopLevelTermStatus.php
            └── filter/
                └── TopLevelTermFilter.php
```

- **TopLevelTermStatus** (Views field) — one matrix *column*. Shows a
  checkmark/dash, or optionally a count, of how many referenced terms roll
  up to the configured top-level term.
- **TopLevelTermFilter** (Views filter) — filters matrix *rows* to nodes
  that reference a chosen top-level term (or any descendant).
- **TopLevelTermTrait** — shared logic used by both plugins to resolve a
  term's top-level ancestor(s), correctly handling terms with **multiple
  parents** (Drupal allows this; a naive "find the root" approach does
  not).

## What changed from the first draft (and why)

1. **Fixed a fatal bug**: the field plugin previously imported
   `Drupal\views\Form\FormStateInterface`, which doesn't exist. It's
   `Drupal\Core\Form\FormStateInterface`.
2. **Fixed multi-parent term handling**: the original code used
   `loadAllParents()` + `end()` to guess "the" root ancestor. Since Drupal
   terms can have more than one parent, that can silently pick a wrong
   root. `TopLevelTermTrait::getTopLevelAncestors()` now walks *every*
   parent branch and returns the complete set of top-level ancestors.
3. **Reduced redundant queries**: the field plugin previously re-loaded the
   target term by UUID on every row. It's now resolved once per request
   and cached statically.
4. **Made the filter configurable**: vocabulary and taxonomy field name are
   now per-instance filter options (matching the field plugin), instead of
   hardcoded values you'd have to edit in code for each vocabulary.
5. **Fixed duplicate rows**: the filter's join could return the same node
   multiple times if it referenced more than one matching term. Added
   `setDistinct(TRUE)`.
6. **Fixed the join-plugin service call**: `\Drupal::views()->pluginManager('join')`
   isn't a real API — corrected to `\Drupal::service('views.join_plugin')`.
7. **Added a count display mode**: the field plugin can now show either a
   boolean checkmark/dash or a numeric count of matching term references
   (including descendants), toggled per column in the field's options
   form.
8. **Vocabulary + Term selects instead of a UUID paste-in**: the field's
   config form has a **Vocabulary** dropdown and a **Target Top Level
   Term** dropdown populated from that vocabulary's first-level terms.
   The UUID is still what's stored under the hood (for config-export
   portability across environments) — you just never have to look one up
   or paste it in by hand. Same pattern on the filter's **Vocabulary**
   dropdown and its value checkboxes.
9. **No live AJAX between the Vocabulary and Term selects, by design**:
   an earlier version of this tried to repopulate the term
   select/checkboxes live via `#ajax` when the vocabulary changed. Nested
   `#ajax` elements inside Views UI's own config-form AJAX dialog are a
   known, longstanding Drupal core limitation
   (drupal.org/project/drupal/issues/2852299) and behave inconsistently
   across versions — in testing here it surfaced as a PHP warning /
   broken form save. The fix was to remove the nested AJAX entirely and
   rely on Drupal's normal form rebuild: **pick a vocabulary, save the
   field or filter once, then reopen it** — the term list will be
   populated from the saved vocabulary. This is slightly less slick but
   is reliable across core versions.
10. **Fixed a SQL error on saving the field**: `FieldPluginBase`'s default
    `query()` assumes every field maps to a real database column, and was
    trying to `SELECT node_field_data.top_level_term_status` — a column
    that doesn't exist, since this field is entirely computed in
    `render()`. The field plugin now overrides `query()` as a no-op (the
    standard fix for computed Views fields) and disables the "click to
    sort" link on the column header, since there's nothing to sort by.

## Installation

1. Copy the `views_term_matrix_field` folder into `modules/custom/`.
2. Enable the module:
   ```
   drush en views_term_matrix_field -y
   ```
3. Clear caches:
   ```
   drush cr
   ```

## Building the matrix view

### Columns (repeat once per first-level term)

1. Edit your View → **Add Fields** → choose **Top Level Taxonomy Term
   Matrix Status**.
2. Set:
   - **Vocabulary** — pick the vocabulary the column's term belongs to,
     then click **Apply** (save this field). Reopen the field's settings.
   - **Target Top Level Term** — now populated with that vocabulary's
     first-level terms; pick the one this column represents.
   - **Taxonomy Reference Field Machine Name** — e.g. `field_categories`.
   - **Display as** — checkmark/dash, or count.
3. Repeat for each top-level term/column.

> The vocabulary and term selects are intentionally **not** live-linked
> via AJAX — see item 9 in the changelog above for why. Pick the
> vocabulary, save, reopen, then pick the term.

### Row filter (optional)

1. **Add Filter Criteria** → choose **Has Top Level Taxonomy Term
   (including children)**.
2. Set:
   - **Vocabulary** — the vocabulary the top-level terms belong to. Save
     and reopen the filter for the value checkboxes below to reflect it.
   - **Taxonomy reference field machine name** — same field as above.
3. Expose the filter (optional) and check off which top-level term(s) to
   filter by. A node matches if it references the term itself or any
   descendant.

## Notes / things to double check for your site

- Both plugins assume the taxonomy reference field lives directly on the
  node bundle you're viewing (`node__{field_name}` table). If your
  taxonomy field lives on a paragraph or another referenced entity, the
  filter's join will need adjusting.
- `TopLevelTermTrait` caches ancestor lookups statically (per PHP
  request/page load), which is fine for typical taxonomy sizes. If you
  have a very large vocabulary (thousands of terms) and a matrix view with
  many rows and columns, consider warming a persistent cache
  (`\Drupal::cache()`) keyed by vocabulary, rebuilt when terms change.
- UUIDs are used as the term identifier (rather than term IDs) so column
  configuration survives being exported/imported between environments via
  configuration management.
- Both plugins share the same `TopLevelTermTrait::getVocabularyOptions()`
  helper for building the Vocabulary dropdown, so the field's term select
  and the filter's value checkboxes are built the same way (each requires
  a save-then-reopen after changing the vocabulary — see the changelog).
