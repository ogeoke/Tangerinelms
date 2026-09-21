<?php
/**
 * Setup Instructions content for each Tangerine Live provider's Configure page.
 *
 * This file returns plain data only (no markup) so it can be reused by any
 * provider without duplicating the accordion/step markup — see
 * setup_instructions.php for the renderer. To document a new provider, add a
 * new top-level key here (matching the $provider value used elsewhere in
 * this plugin) with the same shape.
 *
 * Shape:
 *   'intro'    => string, one-line description shown under the section title
 *   'steps'    => [
 *       [
 *           'title'        => string,
 *           'body'         => string[]              // one or more paragraphs
 *           'list'         => string[]               // optional bullet list
 *           'mapping'      => [                       // optional field-mapping table
 *               'source_label' => string,
 *               'target_label' => string,
 *               'rows'         => [[string $source, string $target], ...],
 *           ],
 *           'code'         => string                 // optional copyable code block
 *           'warning'      => string                 // optional warning callout
 *           'externalLink' => ['label' => string, 'url' => string] // optional CTA button
 *       ],
 *       ...
 *   ]
 *   'docs' => [ ['label' => string, 'url' => string], ... ] // official documentation links
 */

return [

    'msteams' => [
        'intro' => 'Microsoft Teams meetings are created through Microsoft Graph using an application-only (client credentials) connection — there is no per-user sign-in.',
        'steps' => [
            [
                'title' => 'Create a Microsoft Entra application',
                'body' => [
                    'Sign in to the Microsoft Entra admin center and go to Identity → Applications → App registrations → New registration.',
                    'Give it a recognizable name such as "TangerineLive" and register it for the account types appropriate to your organization (usually "Accounts in this organizational directory only").',
                ],
                'externalLink' => [
                    'label' => 'Open Microsoft Entra',
                    'url' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade/',
                ],
            ],
            [
                'title' => 'Copy the Tenant ID and Client ID',
                'body' => [
                    'On the app registration\'s Overview page, copy these two values into the Microsoft Graph Configuration fields above.',
                ],
                'mapping' => [
                    'source_label' => 'Microsoft Entra — Overview',
                    'target_label' => 'TangerineLive',
                    'rows' => [
                        ['Directory (tenant) ID', 'Microsoft Tenant ID'],
                        ['Application (client) ID', 'Client ID'],
                    ],
                ],
            ],
            [
                'title' => 'Create a client secret',
                'body' => [
                    'Go to Certificates & secrets → Client secrets → New client secret, add a description and an expiry, then create it.',
                ],
                'warning' => 'Copy the secret\'s VALUE immediately after creating it — not the Secret ID. Microsoft shows the value once; if you leave the page first, you will need to create a new secret and update it here.',
            ],
            [
                'title' => 'Grant Microsoft Graph permissions',
                'body' => [
                    'Go to API permissions → Add a permission → Microsoft Graph → Application permissions, and add:',
                ],
                'code' => "OnlineMeetings.ReadWrite.All    (Application — required)\nOnlineMeetingArtifact.Read.All  (Application — required only if you use attendance reports)",
                'list' => [
                    'TangerineLive also looks up organizer accounts by email via Microsoft Graph (GET /users/{id}) — both when creating a meeting and when running Test Connection below — so also grant a directory-read permission such as User.Read.All.',
                ],
                'externalLink' => [
                    'label' => 'Microsoft Graph permissions reference',
                    'url' => 'https://learn.microsoft.com/en-us/graph/permissions-reference',
                ],
                'warning' => 'Click "Grant admin consent for [your organization]" after adding these — application permissions do not take effect without tenant-wide admin consent.',
            ],
            [
                'title' => 'Authorize the app for your organizer(s)',
                'body' => [
                    'Application permissions alone are not enough for Teams online meetings: Microsoft also requires an application access policy that explicitly authorizes this Entra application to act on behalf of each organizer. Run the following in Microsoft Teams PowerShell as a Teams administrator:',
                ],
                'code' => "Connect-MicrosoftTeams\n\nNew-CsApplicationAccessPolicy -Identity TangerineLivePolicy -AppIds \"<Application (client) ID>\" -Description \"TangerineLive\"\n\nGrant-CsApplicationAccessPolicy -PolicyName TangerineLivePolicy -Identity \"organizer@yourcompany.com\"",
                'list' => [
                    'Repeat the Grant-CsApplicationAccessPolicy command for every Microsoft 365 user who should be able to organize Teams meetings through TangerineLive, including your Default Organizer below.',
                    'Changes can take up to 30 minutes to take effect.',
                ],
                'externalLink' => [
                    'label' => 'Application access policy documentation',
                    'url' => 'https://learn.microsoft.com/en-us/graph/cloud-communication-online-meeting-application-access-policy',
                ],
            ],
            [
                'title' => 'Set the Default Organizer',
                'body' => [
                    'When a meeting\'s creator has a Microsoft 365 email address that Microsoft Graph can resolve, TangerineLive uses that address as the organizer automatically. The Default Organizer field above is only used as a fallback when that lookup fails.',
                    'It must be an existing Microsoft 365 work/school account in this tenant — not a personal @outlook.com, @hotmail.com or @gmail.com address — licensed for Teams, and covered by the application access policy from the previous step.',
                ],
            ],
            [
                'title' => 'Test the connection',
                'body' => [
                    'Save your changes, then click Test Connection below.',
                ],
                'list' => [
                    'Authenticates with Microsoft Graph using the Tenant ID, Client ID and Client Secret above.',
                    'If a Default Organizer is set, also verifies that the organizer exists in this tenant and that the application access policy allows TangerineLive to read their online meetings.',
                ],
            ],
        ],
        'docs' => [
            ['label' => 'Register an application with the Microsoft identity platform', 'url' => 'https://learn.microsoft.com/en-us/entra/identity-platform/quickstart-register-app'],
            ['label' => 'Microsoft Graph permissions reference', 'url' => 'https://learn.microsoft.com/en-us/graph/permissions-reference'],
            ['label' => 'Configure an application access policy', 'url' => 'https://learn.microsoft.com/en-us/graph/cloud-communication-online-meeting-application-access-policy'],
        ],
    ],

    'zoom' => [
        'intro' => 'Zoom uses two separate applications: a Server-to-Server OAuth app for creating and managing meetings, and a Meeting SDK app for embedding meetings in the browser. They are not interchangeable.',
        'steps' => [
            [
                'title' => 'Open the Zoom App Marketplace',
                'body' => [
                    'Sign in with an account that has developer permissions — the account owner, or an admin whose role has the Server-to-Server OAuth app permission enabled.',
                ],
                'externalLink' => [
                    'label' => 'Open Zoom App Marketplace',
                    'url' => 'https://marketplace.zoom.us/',
                ],
            ],
            [
                'title' => 'Create a Server-to-Server OAuth app',
                'body' => [
                    'Go to Develop → Build App and choose Server-to-Server OAuth. After creating it, open its App Credentials tab and copy the values below into the Server-to-Server OAuth fields above.',
                ],
                'mapping' => [
                    'source_label' => 'Zoom — App Credentials',
                    'target_label' => 'TangerineLive',
                    'rows' => [
                        ['Account ID', 'Account ID'],
                        ['Client ID', 'Client ID'],
                        ['Client Secret', 'Client Secret'],
                    ],
                ],
                'warning' => 'Client Secret is shown once — copy it before leaving the page.',
            ],
            [
                'title' => 'Add the required scopes',
                'body' => [
                    'TangerineLive calls Zoom\'s Meetings API to create, read, update and delete meetings for a user, and calls Get a User both when creating meetings and when running Test Connection below. On the Scopes tab, add the scopes that grant those capabilities.',
                ],
                'list' => [
                    'Search the scope picker for "meeting" and add the create / read / update / delete meeting scopes.',
                    'Search for "user" and add the read-user scope.',
                    'Zoom periodically renames its granular scope IDs, so match by capability rather than an exact scope string.',
                ],
            ],
            [
                'title' => 'Activate the Server-to-Server OAuth app',
                'body' => [
                    'Go to the Activation tab and activate the app. TangerineLive cannot authenticate with Zoom until this app is activated.',
                ],
                'externalLink' => [
                    'label' => 'Create a Server-to-Server OAuth app (Zoom docs)',
                    'url' => 'https://developers.zoom.us/docs/internal-apps/create/',
                ],
            ],
            [
                'title' => 'Create a Meeting SDK app',
                'body' => [
                    'Embedded, in-browser Zoom meetings use a separate Meeting SDK app. Back in Develop → Build App, choose Meeting SDK, create it, then copy its credentials into the Meeting SDK fields above.',
                ],
                'mapping' => [
                    'source_label' => 'Zoom Meeting SDK app',
                    'target_label' => 'TangerineLive',
                    'rows' => [
                        ['SDK Key / Client ID', 'Meeting SDK Key'],
                        ['SDK Secret / Client Secret', 'Meeting SDK Secret'],
                    ],
                ],
                'warning' => 'The Meeting SDK app is a different Zoom app from the Server-to-Server OAuth app above — do not reuse the same credentials for both.',
                'externalLink' => [
                    'label' => 'Zoom Meeting SDK documentation',
                    'url' => 'https://developers.zoom.us/docs/meeting-sdk/',
                ],
            ],
            [
                'title' => 'Test the connection',
                'body' => [
                    'Test Connection authenticates using the Server-to-Server OAuth credentials (Account ID, Client ID, Client Secret) and calls Zoom\'s Get a User endpoint.',
                ],
                'list' => [
                    'It does not check the Meeting SDK Key/Secret — those are only used to generate the in-browser Meeting SDK signature when a meeting is joined, so confirm them by actually starting a meeting.',
                ],
            ],
        ],
        'docs' => [
            ['label' => 'Create a Server-to-Server OAuth app', 'url' => 'https://developers.zoom.us/docs/internal-apps/create/'],
            ['label' => 'Zoom Meeting SDK documentation', 'url' => 'https://developers.zoom.us/docs/meeting-sdk/'],
        ],
    ],

    'jitsimeet' => [
        'intro' => 'Jitsi Meet can run against the free public server, your own self-hosted server, or Jitsi as a Service (JaaS) — the credentials required depend on which one you use.',
        'steps' => [
            [
                'title' => 'Choose your Jitsi deployment',
                'body' => [
                    'Option A — Public Jitsi: leave Jitsi Domain empty. TangerineLive will use the public meet.jit.si server, and App ID, API Key ID and App Secret are not needed.',
                    'Option B — Self-hosted Jitsi: enter your server\'s hostname only, without a protocol — for example meet.yourdomain.com, not https://meet.yourdomain.com. Only set App ID, API Key ID and App Secret if you have enabled JWT authentication on that server (see the warning in the next step).',
                    'Option C — Jitsi as a Service (JaaS): set Jitsi Domain to 8x8.vc, then generate an App ID and API key from the JaaS Console for the next step.',
                ],
                'externalLink' => [
                    'label' => 'Generate a JaaS API key',
                    'url' => 'https://developer.8x8.com/jaas/docs/api-keys-generate-add/',
                ],
            ],
            [
                'title' => 'Authentication credentials',
                'body' => [
                    'App ID, API Key ID and App Secret are only required for Option B (self-hosted with JWT authentication enabled) or Option C (JaaS). They are ignored for the public meet.jit.si server.',
                ],
                'mapping' => [
                    'source_label' => 'JaaS / self-hosted Jitsi',
                    'target_label' => 'TangerineLive',
                    'rows' => [
                        ['App ID', 'App ID'],
                        ['API Key ID (kid)', 'API Key ID'],
                        ['Private key', 'App Secret'],
                    ],
                ],
                'warning' => 'App Secret must be a full RSA private key in PEM format — the text block including -----BEGIN PRIVATE KEY----- ... -----END PRIVATE KEY----- (for example, the .pkcs8 file JaaS lets you download once when generating an API key), not a plain shared passphrase. TangerineLive always signs meeting tokens with RS256 and sends the API Key ID as the token\'s "kid" header, the same scheme JaaS uses — a self-hosted server needs a JWT module that supports RS256 with key-ID lookup, not the classic HS256 shared-secret jitsi-meet-tokens module.',
                'externalLink' => [
                    'label' => 'Self-hosted JWT authentication (Jitsi docs)',
                    'url' => 'https://jitsi.github.io/handbook/docs/devops-guide/token-authentication/',
                ],
            ],
            [
                'title' => 'Test the connection',
                'body' => [
                    'Test Connection only checks that TangerineLive can reach your Jitsi Domain over HTTPS — any response other than a network failure or a server error (HTTP 5xx) counts as reachable.',
                ],
                'list' => [
                    'It does not validate App ID, API Key ID or App Secret, and it does not confirm that JWT authentication is actually configured correctly on the server — the only way to verify that is to start a real meeting.',
                ],
            ],
        ],
        'docs' => [
            ['label' => 'Self-hosted JWT (token) authentication', 'url' => 'https://jitsi.github.io/handbook/docs/devops-guide/token-authentication/'],
            ['label' => 'Generating and adding a JaaS API key', 'url' => 'https://developer.8x8.com/jaas/docs/api-keys-generate-add/'],
        ],
    ],

];
