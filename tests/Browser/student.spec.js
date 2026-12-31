// A student's day: open a lesson, finish it, take the quiz, hand in the assignment, ask in the forum.
import { test, expect } from '@playwright/test';
import { authFile, watch } from './support.js';

test.use({ storageState: authFile('student') });

test('student learns, takes a quiz and hands in work', async ({ page }) => {
    const problems = await watch(page);
    page.on('dialog', (dialog) => dialog.accept());

    // Course page → first lesson
    await page.goto('/student/courses');
    await page.getByRole('link', { name: /Web Basics/ }).first().click();
    await expect(page.getByRole('heading', { name: 'Web Basics' }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: /Start course|Continue|Resume/ }).first()).toBeVisible();
    await page.getByRole('link', { name: /What is HTML\?/ }).first().click();
    await expect(page.locator('main h1')).toHaveText('What is HTML?');
    await expect(page.locator('article.lesson-content li')).toHaveCount(3);

    // Mark complete & continue
    const done = page.getByRole('button', { name: /Mark complete/ });
    if (await done.count()) {
        await done.click();
        await page.waitForLoadState();
    }

    // Quiz
    await page.goto('/student/courses');
    await page.getByRole('link', { name: /Web Basics/ }).first().click();
    await page.getByRole('link', { name: 'Check your knowledge' }).first().click();
    await page.getByRole('link', { name: /Start quiz|Retake|Resume quiz/ }).first().click();
    await expect(page).toHaveURL(/\/quizzes\/\d+\/take/);
    // The quiz saves each answer as it is picked; wait for that before moving on.
    const settle = () => page.waitForLoadState('networkidle');
    await settle();
    await page.getByRole('button', { name: '1', exact: true }).click();
    await settle();
    await page.getByLabel('Structure').check();
    await settle();
    await page.getByRole('button', { name: 'Next' }).click();
    await settle();
    await page.getByLabel('True').check();
    await settle();
    await expect(page.getByText('2 / 2')).toBeVisible();
    await page.locator('section').getByRole('button', { name: 'Submit Quiz' }).click();
    await expect(page).toHaveURL(/\/quiz-attempts\/\d+\/result/);
    await expect(page.getByText('Passed').first()).toBeVisible();
    await expect(page.getByText('100%').first()).toBeVisible();

    // Assignment
    await page.goto('/student/courses');
    await page.getByRole('link', { name: /Web Basics/ }).first().click();
    await page.getByRole('link', { name: 'Build a page' }).first().click();
    await page.fill('#text_answer', 'Hello! I am Sonu and this is my first page.');
    await page.getByRole('button', { name: /Submit assignment|Resubmit/ }).click();
    await page.waitForLoadState();
    await expect(page.getByText(/submitted|handed in/i).first()).toBeVisible();

    // Forum reply
    await page.goto('/student/courses');
    await page.getByRole('link', { name: /Web Basics/ }).first().click();
    await page.getByRole('link', { name: 'Course discussion' }).click();
    await page.getByRole('link', { name: 'Where do I start?' }).click();
    const reply = `Thanks! (browser test ${Date.now()})`;
    await page.fill('#reply-body', reply);
    await page.getByRole('button', { name: 'Post reply' }).click();
    await expect(page.getByText(reply).first()).toBeVisible();

    expect(problems).toEqual([]);
});
