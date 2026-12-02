import { expect, test, type Locator, type Page } from '@playwright/test';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { parse } from 'yaml';

/**
 * Generic runner: every *.scenario.yaml in ../scenarios becomes one test.
 * Scenarios are data that a human tester reviews. Do not add test code per scenario;
 * extend the small vocabulary below instead.
 */

type Target = {
    label?: string;
    role?: Parameters<Page['getByRole']>[0];
    name?: string;
    text?: string;
    placeholder?: string;
    testId?: string;
    css?: string;
};

type Expectation = {
    text?: string;
    noText?: string;
    url?: string;
    title?: string;
    visible?: Target;
    hidden?: Target;
    value?: Target & { value: string };
};

type Step = {
    say?: string;
    goto?: string;
    fill?: Target & { value: string };
    click?: Target;
    select?: Target & { option: string };
    check?: Target;
    uncheck?: Target;
    press?: string;
    expect?: Expectation;
};

type Scenario = {
    id: string;
    title: string;
    status: 'proposed' | 'approved' | 'retired';
    steps: Step[];
};

const scenarioDir = join(__dirname, '..', 'scenarios');
const includeProposed = process.env.E2E_INCLUDE_PROPOSED === '1';

function locate(page: Page, target: Target): Locator {
    if (target.label !== undefined) return page.getByLabel(target.label);
    if (target.role !== undefined) return page.getByRole(target.role, target.name === undefined ? {} : { name: target.name });
    if (target.text !== undefined) return page.getByText(target.text);
    if (target.placeholder !== undefined) return page.getByPlaceholder(target.placeholder);
    if (target.testId !== undefined) return page.getByTestId(target.testId);
    if (target.css !== undefined) return page.locator(target.css);

    throw new Error(`Step has no usable target: ${JSON.stringify(target)}`);
}

async function check(page: Page, expectation: Expectation): Promise<void> {
    if (expectation.text !== undefined) await expect(page.getByText(expectation.text).first()).toBeVisible();
    if (expectation.noText !== undefined) await expect(page.getByText(expectation.noText)).toHaveCount(0);
    if (expectation.url !== undefined) await expect(page).toHaveURL(new RegExp(escapeRegExp(expectation.url)));
    if (expectation.title !== undefined) await expect(page).toHaveTitle(new RegExp(escapeRegExp(expectation.title)));
    if (expectation.visible !== undefined) await expect(locate(page, expectation.visible).first()).toBeVisible();
    if (expectation.hidden !== undefined) await expect(locate(page, expectation.hidden)).toBeHidden();
    if (expectation.value !== undefined) await expect(locate(page, expectation.value)).toHaveValue(expectation.value.value);
}

async function run(page: Page, step: Step): Promise<void> {
    if (step.goto !== undefined) await page.goto(step.goto);
    if (step.fill !== undefined) await locate(page, step.fill).fill(step.fill.value);
    if (step.select !== undefined) await locate(page, step.select).selectOption({ label: step.select.option });
    if (step.check !== undefined) await locate(page, step.check).check();
    if (step.uncheck !== undefined) await locate(page, step.uncheck).uncheck();
    if (step.click !== undefined) await locate(page, step.click).click();
    if (step.press !== undefined) await page.keyboard.press(step.press);
    if (step.expect !== undefined) await check(page, step.expect);
}

function describe(step: Step): string {
    return step.say ?? JSON.stringify(step);
}

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

const files = readdirSync(scenarioDir).filter((file) => file.endsWith('.scenario.yaml')).sort();

function skipReason(scenario: Scenario): string | null {
    if (scenario.status === 'retired') return 'retired';
    if (scenario.status === 'proposed' && !includeProposed) return 'proposed, waiting for review by a tester';

    return null;
}

for (const file of files) {
    const scenario = parse(readFileSync(join(scenarioDir, file), 'utf8')) as Scenario;
    const title = `${scenario.id}: ${scenario.title}`;
    const reason = skipReason(scenario);

    // Declared as skipped up front, so no browser starts for a scenario that does not run.
    if (reason !== null) {
        test.skip(`${title} [${reason}]`, () => {});
        continue;
    }

    test(title, async ({ page }) => {
        for (const [index, step] of scenario.steps.entries()) {
            await test.step(`${index + 1}. ${describe(step)}`, () => run(page, step));
        }
    });
}
