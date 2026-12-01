import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

const root = process.cwd();
const allowedFiles = new Set([
    // System-wide daily metrics snapshot; intentionally iterates every tenant's sessions/tournaments.
    'app/Console/Commands/CaptureDashboardMetrics.php',
    'app/Console/Commands/CreateSuperAdmin.php',
    // Operator CLI: looks up one event by slug regardless of the (absent) tenant context.
    'app/Console/Commands/RenumberEventFixtures.php',
    // Logo files are shared on the public disk: only an exists() check across tenants,
    // so a file still used by another organization is never deleted.
    'app/Http/Controllers/ParticipantController.php',
    // Includes trashed participants but filters organization_id explicitly.
    'app/Http/Requests/Participant/UpdateParticipantRequest.php',
    'app/Models/Concerns/BelongsToOrganization.php',
    'app/Services/DuplicateSportCategoryCleanupService.php',
    'app/Services/ParticipantService.php',
    'app/Services/TournamentService.php',
]);
const needles = ['withoutOrganizationScope(', 'withoutGlobalScopes(', 'withoutGlobalScope('];
const violations = [];

function scan(directory) {
    for (const name of readdirSync(directory)) {
        const path = join(directory, name);
        const stat = statSync(path);
        if (stat.isDirectory()) {
            scan(path);
            continue;
        }
        if (!path.endsWith('.php')) continue;

        const file = relative(root, path).replaceAll('\\', '/');
        const source = readFileSync(path, 'utf8');
        if (needles.some((needle) => source.includes(needle)) && !allowedFiles.has(file)) {
            violations.push(file);
        }
    }
}

scan(join(root, 'app'));

if (violations.length) {
    console.error(`Unapproved tenant-scope bypass found:\n${violations.join('\n')}`);
    process.exit(1);
}

console.log('Tenant-scope bypass allowlist passed.');
