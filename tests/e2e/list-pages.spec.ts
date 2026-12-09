import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

// The settings that change how a result looks sit in a panel that opens on request.
async function openView(page: Page): Promise<void> {
    const panel = page.locator('[data-test="view-options"]');

    if (
        !(await panel.evaluate((element: HTMLDetailsElement) => element.open))
    ) {
        await panel.locator('summary').click();
    }
}

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

test('areas and equipment are added with a name in another language in one dialog, and a deactivated entry leaves the list @FR-ADM-018 @FR-BKG-006 @FR-ADM-017 @FR-ADM-019 @FR-ADM-020 @FR-SRC-012 @FR-SRC-004 @FR-SRC-005 @FR-SRC-007 @FR-SRC-016 @FR-SRC-018 @FR-SRC-019 @FR-SRC-009 @FR-LST-007 @FR-LST-021 @FR-LST-032 @FR-LST-033 @FR-LST-034 @FR-LST-012 @FR-LST-014 @FR-LST-043 @FR-LST-046 @FR-LST-062 @FR-LST-017 @FR-LST-050 @FR-LST-052 @FR-LST-054 @FR-LST-057 @FR-LST-058 @FR-LST-061 @FR-LST-022 @FR-SER-016 @FR-LST-063', async ({
    page,
}) => {
    const name = `Area ${Date.now().toString(36)}`;
    await signInAsAdministrator(page, messages, '', 'e2e-admin-lists');
    await page.goto('/admin/publication-areas');

    // Adding offers the names per language at once.
    await page.locator('[data-test="add-area"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('#area-name').fill(name);
    await dialog.locator('[data-test="translations"] summary').click();
    const other = dialog.locator('[data-test="translations"] input').first();
    await other.fill(`${name} bis`);
    await dialog.locator('[data-test="save-area"]').click();
    await expect(dialog).toHaveCount(0);
    const row = page
        .locator('[data-test="area-row"]')
        .filter({ hasText: name });
    await expect(row).toHaveCount(1);

    // Editing is the same dialog, filled.
    await row.locator('[data-test="edit-area"]').click();
    await dialog.locator('[data-test="translations"] summary').click();
    await expect(
        dialog.locator('[data-test="translations"] input').first(),
    ).toHaveValue(`${name} bis`);

    // A deactivated area is hidden until the switch shows it, last and labelled.
    await dialog.locator('[data-test="toggle-area"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toHaveCount(0);
    await page.locator('[data-test="show-deactivated"]').click();
    await expect(row).toContainText(messages['catalogs.deactivated']);

    // The page of rooms and equipment follows the same pattern.
    const piece = `Screen ${Date.now().toString(36)}`;
    await page.goto('/resources');

    // One kind of resource at a time; the rooms are read-only rows.
    await page
        .getByRole('button', { name: messages['resources.rooms'], exact: true })
        .click();
    await expect(page.locator('[data-test="room-row"]').first()).toBeVisible();
    await expect(page.locator('main input[name="name"]')).toHaveCount(0);

    // Adding offers the names per language at once.
    await page
        .getByRole('button', {
            name: messages['resources.equipment'],
            exact: true,
        })
        .click();
    await page.locator('[data-test="add-equipment"]').click();
    await dialog.locator('#entry-name').fill(piece);
    await dialog.locator('[data-test="translations"] summary').click();
    await dialog
        .locator('[data-test="translations"] input')
        .first()
        .fill(`${piece} bis`);
    await dialog.locator('[data-test="save-entry"]').click();
    await expect(dialog).toHaveCount(0);
    const pieceRow = page
        .locator('[data-test="equipment-row"]')
        .filter({ hasText: piece });
    await expect(pieceRow).toHaveCount(1);

    // Editing is the same dialog, filled.
    await pieceRow.locator('[data-test="edit-entry"]').click();
    await dialog.locator('[data-test="translations"] summary').click();
    await expect(
        dialog.locator('[data-test="translations"] input').first(),
    ).toHaveValue(`${piece} bis`);

    // A deactivated piece is hidden until the switch shows it, last and labelled.
    await dialog.locator('[data-test="toggle-entry"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(pieceRow).toHaveCount(0);
    await page.locator('[data-test="show-deactivated"]').click();
    await expect(pieceRow).toContainText(messages['resources.deactivated']);

    // List groups follow the pattern too; the group for lists without a group cannot be deactivated.
    const group = `Group ${Date.now().toString(36)}`;
    await page.goto('/admin/list-groups');
    await page.locator('[data-test="add-group"]').click();
    await dialog.locator('#group-name').fill(group);
    await dialog.locator('[data-test="save-group"]').click();
    await expect(dialog).toHaveCount(0);
    const groupRow = page
        .locator('[data-test="group-row"]')
        .filter({ hasText: group });
    await expect(groupRow).toHaveCount(1);
    await page
        .locator('[data-test="group-row"]')
        .filter({ hasText: messages['list_groups.ungrouped'] })
        .locator('[data-test="edit-group"]')
        .click();
    await expect(dialog.locator('[data-test="save-group"]')).toBeVisible();
    await expect(dialog.locator('[data-test="toggle-group"]')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await groupRow.locator('[data-test="edit-group"]').click();
    await dialog.locator('[data-test="toggle-group"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(groupRow).toHaveCount(0);

    // The criteria catalog: an entry is narrowed to fewer operators, deactivated and brought back.
    await page.goto('/admin/criteria');
    const topic = page
        .locator('[data-test="criterion"]')
        .filter({ hasText: messages['criteria.attribute.topic'] });
    const startsWith = dialog.getByRole('checkbox', {
        name: messages['criteria.operator.starts_with'],
    });
    await topic.locator('[data-test="edit-criterion"]').click();
    await startsWith.setChecked(false);
    await dialog.locator('[data-test="save-criterion"]').click();
    await expect(dialog).toHaveCount(0);
    await topic.locator('[data-test="edit-criterion"]').click();
    await expect(startsWith).not.toBeChecked();
    await startsWith.setChecked(true);
    await dialog.locator('[data-test="save-criterion"]').click();
    await expect(dialog).toHaveCount(0);

    await topic.locator('[data-test="edit-criterion"]').click();
    await dialog.locator('[data-test="toggle-criterion"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(topic).toHaveCount(0);
    await page.locator('[data-test="show-deactivated"]').click();
    await expect(topic).toContainText(messages['catalogs.deactivated']);
    await topic.locator('[data-test="edit-criterion"]').click();
    await dialog.locator('[data-test="toggle-criterion"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(topic).not.toContainText(messages['catalogs.deactivated']);

    // The ad-hoc search: rows are built, the address names the search, and a chip removes a row.
    await page.goto('/search/advanced');
    await expect(page.locator('[data-test="no-criterion"]')).toBeVisible();
    await page.locator('[data-test="add-criterion"]').click();
    await page.locator('[data-test="common-full_text"]').click();
    const rows = page.locator('[data-test="search-row"]');
    await rows.nth(0).locator('[data-test="row-value"]').fill(`zz${name}`);
    await expect(
        rows.nth(0).locator('[data-test="full-text-covers"]'),
    ).toBeVisible();
    await page.locator('[data-test="add-criterion"]').click();
    await page.locator('[data-test="add-title"]').click();
    await rows
        .nth(1)
        .locator('[data-test="row-operator"]')
        .selectOption('is_not_empty');
    await rows.nth(1).locator('[data-test="row-linkage"]').selectOption('or');
    await expect(rows.nth(1).locator('[data-test="row-value"]')).toHaveCount(0);

    // A row is inserted between the two and removed again; the others stay as they are.
    await rows.nth(1).locator('[data-test="insert-row"]').click();
    await expect(rows).toHaveCount(3);
    await expect(
        rows.nth(2).locator('[data-test="row-attribute"]'),
    ).toHaveValue('title');
    await rows.nth(1).locator('[data-test="remove-row"]').click();
    await expect(rows).toHaveCount(2);
    await expect(rows.nth(0).locator('[data-test="row-value"]')).toHaveValue(
        `zz${name}`,
    );

    // Only what applies to a selected kind is offered.
    await page.locator('[data-test="add-criterion"]').click();
    await expect(page.locator('[data-test="common-status"]')).toBeVisible();
    await page.locator('[data-test="kind-event"]').uncheck();
    await expect(page.locator('[data-test="common-status"]')).toHaveCount(0);
    await page.locator('[data-test="kind-event"]').check();
    await page.locator('[data-test="add-criterion"]').click();

    await page.locator('[data-test="run-search"]').click();
    await expect(page).toHaveURL(
        /c%5B0%5D%5Ba%5D=full_text.*c%5B1%5D%5Bl%5D=or/,
    );
    await expect(page.locator('[data-test="summary-chip"]')).toHaveCount(2);
    await expect(page.locator('[data-test="search-count"]')).toBeVisible();
    await expect(
        page.locator('[data-test="found-booking"]').first(),
    ).toBeVisible();

    // Reloading the address reproduces the search.
    await page.reload();
    await expect(rows).toHaveCount(2);
    await expect(rows.nth(0).locator('[data-test="row-value"]')).toHaveValue(
        `zz${name}`,
    );
    await expect(rows.nth(1).locator('[data-test="row-linkage"]')).toHaveValue(
        'or',
    );

    // Without the second row nothing matches; without any row nothing is searched.
    await page.locator('[data-test="remove-chip"]').nth(1).click();
    await expect(page.locator('[data-test="summary-chip"]')).toHaveCount(1);
    await expect(page.locator('[data-test="nothing-found"]')).toBeVisible();
    await page.locator('[data-test="remove-chip"]').click();
    await expect(page.locator('[data-test="no-criterion"]')).toBeVisible();
    await expect(page).toHaveURL(/\/search\/advanced$/);

    // A row without its value is refused and named.
    await page.locator('[data-test="add-criterion"]').click();
    await page.locator('[data-test="common-start"]').click();
    await page.locator('[data-test="run-search"]').click();
    await expect(page.locator('[data-test="search-problems"]')).toContainText(
        messages['search.fault.value_count'],
    );
    await expect(page.locator('[data-test="search-count"]')).toHaveCount(0);

    // A search is saved as a list: the editor opens with its rows, and a prioritised row is framed.
    const listName = `List ${name}`;
    await page.goto('/search/advanced?c[0][a]=title&c[0][o]=is_not_empty');
    await page.locator('[data-test="save-as-list"]').click();
    await expect(page).toHaveURL(/\/lists\/create\?/);
    await expect(rows).toHaveCount(1);
    await page.locator('#list-name').fill(listName);
    await page.locator('[data-test="add-criterion"]').click();
    await page.locator('[data-test="add-title"]').click();
    await rows
        .nth(1)
        .locator('[data-test="row-operator"]')
        .selectOption('is_not_empty');
    await expect(page.locator('[data-test="priority-group"]')).toHaveCount(0);
    await rows
        .nth(1)
        .locator('[data-test="row-linkage"]')
        .selectOption('prioritised_or');
    await expect(
        page.locator('[data-test="priority-group"] [data-test="search-row"]'),
    ).toHaveCount(2);

    // The list gets a column with a heading of its own and is ordered by title, descending.
    const columns = page.locator('[data-test="column-row"]');
    const defaults = await columns.count();
    await page.locator('[data-test="add-column"]').click();
    await expect(columns).toHaveCount(defaults + 1);
    await columns
        .last()
        .locator('[data-test="column-attribute"]')
        .selectOption('created_at');
    await columns.last().locator('[data-test="column-label"]').fill('Entered');
    await page
        .locator('[data-test="sort-attribute"]')
        .first()
        .selectOption('title');
    await page
        .locator('[data-test="sort-direction"]')
        .first()
        .selectOption('desc');
    await page.locator('[data-test="colour-rule"]').selectOption('status');
    await page.locator('[data-test="save-list"]').click();

    // The list shows its definition in words, the group framed, and its result.
    await expect(page).toHaveURL(/\/lists\/\d+$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(listName);
    await page.locator('[data-test="list-definition"] summary').click();
    await expect(
        page.locator(
            '[data-test="priority-group"] [data-test="definition-row"]',
        ),
    ).toHaveCount(2);
    await expect(page.locator('[data-test="search-count"]')).toBeVisible();

    // The result view: past bookings on request, the columns and the order of the list.
    await openView(page);
    await page.locator('[data-test="filter-past"]').click();
    await page.locator('[data-test="apply-filter"]').click();
    await expect(page).toHaveURL(/past=1/);
    const headings = page.locator('[data-test="result-column"]');
    // A heading holds its name and the way to its micro statistic.
    await expect(headings.last()).toContainText('Entered');
    await expect(
        headings.filter({ hasText: messages['criteria.attribute.title'] }),
    ).toHaveAttribute('aria-sort', 'descending');

    // A heading sorts the result, and the address names the order.
    await headings.first().locator('[data-test="sort-column"]').click();
    await expect(page).toHaveURL(/sort=start/);
    await expect(headings.first()).toHaveAttribute('aria-sort', 'ascending');
    await page.reload();
    await expect(headings.first()).toHaveAttribute('aria-sort', 'ascending');

    // Ordered by start, months can be named; the address keeps the choice.
    await openView(page);
    await page.locator('[data-test="separate-months"]').click();
    await page.locator('[data-test="apply-filter"]').click();
    await expect(page).toHaveURL(/sep=month/);
    await expect(page.locator('[data-test="separate-months"]')).toHaveAttribute(
        'aria-checked',
        'true',
    );
    await expect(page.locator('[data-test="separator"]').first()).toBeVisible();

    // The list colours by its rule, and a column counts the whole result without leaving it.
    await expect(page.locator('[data-test="colour-legend"]')).toContainText(
        messages['criteria.attribute.status'],
    );
    await page.locator('[data-test="count-column"]').first().click();
    await expect(page).toHaveURL(/stat=start/);
    await expect(page.locator('[data-test="statistic-scope"]')).toBeVisible();
    await expect(
        page.locator('[data-test="statistic-row"]').first(),
    ).toBeVisible();
    await page.locator('[data-test="close-statistic"]').click();
    await expect(page).not.toHaveURL(/stat=/);
    await openView(page);
    await page.locator('[data-test="separate-months"]').click();
    await page.locator('[data-test="apply-filter"]').click();
    await expect(page).not.toHaveURL(/sep=/);

    // A row opens its booking, and the booking leads back to the result as it was.
    const shown = page.url();
    // A saved list is exported from its own form, and the form leads back to the result.
    await page.locator('[data-test="export-list"]').click();
    await expect(page.locator('[data-test="export-form"]')).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(shown);
    await page.locator('[data-test="open-booking"]').first().click();
    await expect(page).toHaveURL(/\/bookings\/\d+\?from=/);
    await page.locator('[data-test="back-to-result"]').click();
    await expect(page).toHaveURL(shown);
    // From a row with rooms the availability of them is one step away, and it leads to the booking.
    await page.locator('[data-test="row-availability"]').first().click();
    await expect(page).toHaveURL(/\/bookings\/\d+\/availability$/);
    await page.goBack();
    await expect(page).toHaveURL(shown);

    // Narrowing keeps the order and is cleared in one step.
    await page.locator('[data-test="filter-text"]').fill('zzzznothing');
    await page.locator('[data-test="apply-filter"]').click();
    await expect(page).toHaveURL(/q=zzzznothing/);
    await expect(page.locator('[data-test="nothing-found"]')).toBeVisible();
    await page.locator('[data-test="reset-filter"]').click();
    await expect(page).not.toHaveURL(/q=/);
    await expect(page).toHaveURL(/sort=start/);
    await page.locator('[data-test="stored-order"]').click();
    await expect(page).toHaveURL(/\/lists\/\d+$/);

    // The catalogue finds it by name; it starts private, and a favourite joins the navigation.
    await page.goto('/lists');
    await page.locator('[data-test="list-search"]').fill(listName);
    const entry = page.locator('[data-test="catalogue-list"]');
    await expect(entry).toHaveCount(1);
    await expect(entry).toContainText(messages['lists.visibility.private']);
    const favourite = page
        .locator('nav')
        .getByRole('link', { name: listName, exact: true });
    await expect(favourite).toHaveCount(0);
    await entry.locator('[data-test="toggle-favourite"]').click();
    await expect(favourite).toHaveCount(1);

    // Folded groups stay folded for the session.
    await page.locator('[data-test="list-search"]').fill('');
    await page.locator('[data-test="toggle-all"]').click();
    await expect(
        page.locator('[data-test="list-group"][aria-expanded="true"]'),
    ).toHaveCount(0);
    await page.reload();
    await expect(
        page.locator('[data-test="list-group"]').first(),
    ).toBeVisible();
    await expect(
        page.locator('[data-test="list-group"][aria-expanded="true"]'),
    ).toHaveCount(0);
    await page.locator('[data-test="toggle-all"]').click();
    await expect(
        page.locator('[data-test="list-group"][aria-expanded="false"]'),
    ).toHaveCount(0);

    // Deleting selected lists asks first and names their number.
    await page.locator('[data-test="list-search"]').fill(listName);
    await entry.locator('[data-test="select-list"]').check();
    await page.locator('[data-test="bulk-delete"]').click();
    await expect(page.locator('[data-test="delete-count"]')).toContainText('1');
    await page.locator('[data-test="confirm-delete"]').click();
    await expect(entry).toHaveCount(0);
    await expect(favourite).toHaveCount(0);

    // The booking list shows a list and says which; the colour rule is the reader's, in the address.
    await page.goto('/bookings');
    await expect(page.locator('[data-test="shown-list"]')).toContainText(
        messages['lists.builtin.everything_current'],
    );
    await openView(page);
    await page
        .locator('[data-test="colour-rule"]')
        .selectOption('series_member');
    await page.locator('[data-test="apply-filter"]').click();
    await expect(page).toHaveURL(/colour=series_member/);
    await expect(page.locator('[data-test="colour-legend"]')).toContainText(
        messages['lists.colour.series_member'],
    );
    await page.locator('[data-test="open-list"]').click();
    await expect(page).toHaveURL(/\/lists\/\d+$/);

    // The reader shows the list in columns of their own, and takes them back.
    const sortable = page.locator('[data-test="sort-column"]');
    const columnCount = await sortable.count();
    await page.locator('[data-test="choose-columns"]').click();
    const picker = page.getByRole('dialog');
    await picker.locator('[data-test="chosen-remove"]').first().click();
    await picker.locator('[data-test="apply-columns"]').click();
    await expect(page.locator('[data-test="columns-personal"]')).toBeVisible();
    await expect(sortable).toHaveCount(columnCount - 1);
    await page.reload();
    await expect(sortable).toHaveCount(columnCount - 1);
    await page.locator('[data-test="reset-columns"]').click();
    await expect(page.locator('[data-test="columns-personal"]')).toHaveCount(0);
    await expect(sortable).toHaveCount(columnCount);
});
