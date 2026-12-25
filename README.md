# Taxonomy Matrix Views Field & Filter

## Introduction

This module adds a field and a filter for views of content. Use them to build a
matrix table: each row is a content item, and each column is a top-level
taxonomy term. An item counts for a column if it is tagged with that term or any
term below it.

- **Top Level Taxonomy Term Matrix Status** (field): one column of the table.
  Shows a checkmark or a dash, or the number of matching terms.
- **Has Top Level Taxonomy Term (including children)** (filter): lists only the
  items that belong to the chosen top-level terms, or only those that don't.

Terms with several parents count for every top-level term above them.

Before you use it:

- The term reference field must be on the content itself, not on a paragraph or
  other item it refers to.
- The table can't be sorted by a matrix column.
- If every term chosen in the filter has been deleted, the filter does nothing
  and the view lists all rows.

## Requirements

- Drupal 11.5 or later, with the core Node, Taxonomy and Views modules
- PHP 8.3 or later

Sites on Drupal 10 should stay on version 0.1.0.

## Installation

Install as you would any custom Drupal module. If this repository is listed in
your project's `composer.json`:

```bash
composer require slattery/views_term_matrix_field:^3.0
drush pm:install views_term_matrix_field
```

### Upgrading from 0.1.0

Existing views keep their settings, but views that use the filter may list
different rows, because 3.0.0 fixes these bugs:

- Combined with other filters, such as *Published*, the filter could leave out
  matching rows or list wrong ones.
- *Is not one of* worked like *Is one of*. If a view relied on that, change its
  operator to *Is one of*.
- With a relationship, the filter checked the view's own content instead of the
  related content.

## Configuration

### Add a column

1. Create or edit a view of **Content** in the **Table** format.
2. Add the field **Top Level Taxonomy Term Matrix Status**.
3. Choose the **Vocabulary**, enter the machine name of the term reference
   field, such as `field_categories`, and apply.
4. Open the field's settings again and choose the **Target Top Level Term**.
5. Under **Display as**, choose a checkmark or dash, or a count.
6. Repeat for each column, then save the view.

### Filter the rows

1. Add the filter **Has Top Level Taxonomy Term (including children)**.
2. Choose the **Vocabulary**, enter the machine name of the term reference
   field, and apply.
3. Open the filter's settings again and choose the terms.

The list of terms only changes after you apply a new vocabulary and open the
settings again. This is on purpose: updating it live is unreliable inside the
Views settings dialog (see <https://www.drupal.org/i/2852299>).

Terms are stored by UUID, so a view can be exported to another site that has the
same terms.

With the core Help module installed, these steps are also at
`/admin/help/topic/views_term_matrix_field.building_a_matrix`.

## Maintainers

- [slattery](https://github.com/slattery)
