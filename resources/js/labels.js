import { date, t } from './kit/i18n';
import en from './messages/en';

/**
 * Turns codes and system-written texts from the API into words in the user's language.
 *
 * Accounts and roles are stored data, so their names are not translated in general. The ones the
 * seeders create are the exception: they are shown translated as long as nobody has renamed them.
 * Anything a user added or renamed keeps the stored name.
 */
export const accountName = (code, stored) => (en.accounts.standard[code] === stored ? t(`accounts.standard.${code}`) : stored);

export const roleLabel = (role) => (en.users.standard[role.name] === role.label ? t(`users.standard.${role.name}`) : role.label);

export const roleList = (user) => user?.roles.map(roleLabel).join(t('common.comma')) || t('common.noRole');

/** "stock.issue" → "Issue stock", "stock.*" and "*" → the "all" text of that group. */
export const grantLabel = (grant) => t(`users.grants.${grant.replace('*', 'all')}`);

/** A journal line names its account as "1300 Inventory": the code, then the stored name. */
export function splitAccount(account) {
    const [code, ...name] = account.split(' ');
    return { code, name: name.join(' ') };
}

/**
 * The ledger stores the description InventoryService wrote, in English ("Stock issue GLS-4MM").
 * Entries that come from a stock movement always use one of these four openings, so they can be
 * translated here; any other description is shown as it is stored.
 */
const openings = { 'Stock receipt ': 'receipt', 'Stock issue ': 'issue', 'Stock count gain ': 'gain', 'Stock count loss ': 'loss' };

export function entryDescription(entry) {
    const opening = entry.source?.type === 'stock_movement' && Object.keys(openings).find((text) => entry.description.startsWith(text));
    return opening ? t(`journal.auto.${openings[opening]}`, { sku: entry.description.slice(opening.length) }) : entry.description;
}

/** Movements and batches are dated by day in UTC; reading the day itself keeps it from slipping in other time zones. */
export const day = (isoDateTime) => date(isoDateTime?.slice(0, 10));
