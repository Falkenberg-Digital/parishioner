import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

const pdf = Buffer.from(
    '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n',
);

test('an editor attaches a document, downloads it, and a file with a script is refused @FR-EVT-022 @NFR-SEC-031 @NFR-SEC-032', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-documents');
    await page.goto('/bookings/1');
    const documents = page.locator('[data-test="documents"]');

    await documents
        .getByLabel(messages['documents.file'], { exact: true })
        .setInputFiles({
            name: 'seating plan.pdf',
            mimeType: 'application/pdf',
            buffer: pdf,
        });
    await documents
        .getByLabel(messages['documents.label'])
        .last()
        .fill('Seating plan');
    await page.locator('[data-test="add-document"]').click();
    const link = documents.getByRole('link', { name: 'Seating plan' });
    await expect(link).toBeVisible();

    const download = page.waitForEvent('download');
    await link.click();
    expect((await download).suggestedFilename()).toBe('seating plan.pdf');

    await documents
        .getByLabel(messages['documents.file'], { exact: true })
        .setInputFiles({
            name: 'with-script.pdf',
            mimeType: 'application/pdf',
            buffer: Buffer.from(
                '%PDF-1.4\n<< /S /JavaScript /JS (app.alert(1)) >>\n%%EOF\n',
            ),
        });
    await page.locator('[data-test="add-document"]').click();
    await expect(documents).toContainText(
        messages['documents.problem.active_content'],
    );
    await expect(
        documents.getByRole('link', { name: 'with-script.pdf' }),
    ).toHaveCount(0);

    await documents
        .getByRole('button', {
            name: messages['documents.remove_named'].replace(
                ':title',
                'Seating plan',
            ),
        })
        .click();
    await expect(link).toHaveCount(0);
});
