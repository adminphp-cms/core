/**
 * The assistants the account page tells how to connect with an access key. Each one has a program
 * reading its settings from a command or a file; what its online version accepts is said in
 * `account.tokens.assistants` of the lang files.
 */
export type AssistantName = 'claude' | 'openai' | 'google' | 'mistral'

export interface Assistant {
    name: AssistantName
    label: string
    /** The setting to run or paste, holding the key. */
    snippet: (serverName: string, url: string, token: string) => string
}

export const assistants: Assistant[] = [
    {
        name: 'claude',
        label: 'Claude',
        snippet: (serverName, url, token) => `claude mcp add --transport http ${serverName} ${url} --header "Authorization: Bearer ${token}"`,
    },
    {
        name: 'openai',
        label: 'OpenAI',
        snippet: (serverName, url, token) => [`[mcp_servers.${serverName}]`, `url = "${url}"`, `http_headers = { Authorization = "Bearer ${token}" }`].join('\n'),
    },
    {
        name: 'google',
        label: 'Google',
        snippet: (serverName, url, token) => `agy mcp add --type http -H "Authorization: Bearer ${token}" ${serverName} ${url}`,
    },
    {
        name: 'mistral',
        label: 'Mistral',
        snippet: (serverName, url, token) =>
            [
                '[[mcp_servers]]',
                `name = "${serverName}"`,
                'transport = "streamable-http"',
                `url = "${url}"`,
                '',
                '[mcp_servers.auth]',
                'type = "static"',
                `headers = { Authorization = "Bearer ${token}" }`,
            ].join('\n'),
    },
]
