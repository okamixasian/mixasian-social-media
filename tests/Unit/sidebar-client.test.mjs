import assert from 'node:assert/strict';
import test from 'node:test';
import {
    createSidebarSearch,
    filterSidebarClients,
    sidebarClientContext,
} from '../../resources/js/lib/sidebar-client.ts';

const clients = [
    {
        id: 1,
        name: 'Alpha Studio',
        can_restore: true,
        meta_connection: null,
        avatar_key: null,
        avatar_revision: null,
    },
    {
        id: 2,
        name: 'Beta Cafe',
        can_restore: false,
        meta_connection: null,
        avatar_key: null,
        avatar_revision: null,
    },
];

void test('filterSidebarClients matches case-insensitively and handles empty query', () => {
    assert.deepEqual(filterSidebarClients(clients, ''), clients);
    assert.deepEqual(
        filterSidebarClients(clients, '  alpha ').map((client) => client.id),
        [1],
    );
    assert.deepEqual(filterSidebarClients(clients, 'missing'), []);
});

void test('sidebarClientContext restores only active connected client on home', () => {
    const active = sidebarClientContext(
        'home',
        { sidebarClients: clients },
        '1',
    );
    assert.equal(active.homeClientId, 1);
    assert.equal(active.selected?.id, 1);
    assert.equal(active.rememberedId, '1');

    const inactive = sidebarClientContext(
        'home',
        { sidebarClients: clients },
        '2',
    );
    assert.equal(inactive.homeClientId, undefined);
    assert.equal(inactive.selected, undefined);
    assert.equal(inactive.rememberedId, null);
});

void test('sidebarClientContext keeps explicit inactive workspace selected', () => {
    const context = sidebarClientContext(
        'clients/show',
        {
            sidebarClients: clients,
            client: { id: 2, name: 'Beta Cafe', is_active: false },
            tab: 'settings',
        },
        null,
    );
    assert.equal(context.selected?.id, 2);
    assert.equal(context.activeTab, 'settings');
    assert.equal(context.rememberedId, null);
});

void test('createSidebarSearch clears immediately and debounces non-empty queries', async () => {
    const seen = [];
    const search = createSidebarSearch((query) => seen.push(query));
    search.update('ab');
    search.update('abc');
    assert.deepEqual(seen, []);
    search.update('');
    assert.deepEqual(seen, ['']);
    search.update('beta');
    await new Promise((resolve) => setTimeout(resolve, 350));
    assert.deepEqual(seen, ['', 'beta']);
});
