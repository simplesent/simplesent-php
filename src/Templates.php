<?php

namespace SimpleSent;

class Templates
{
    public function __construct(private SimpleSent $client)
    {
    }

    /**
     * Keys: name, html (required); alias, from, subject, reply_to, preview_text, text,
     * variables [['key' => 'NAME', 'type' => 'string'|'number', 'fallback_value' => ...]].
     * Put {{{NAME}}} in the html where a variable goes. A new template is a draft: publish() it before sending with it.
     * Send with it: $client->emails->send(['to' => ..., 'template' => ['id' => 'alias-or-id', 'variables' => ['NAME' => 'Ada']]]).
     */
    public function create(array $template): array
    {
        return $this->client->request('POST', '/templates', $template);
    }

    public function get(string $idOrAlias): array
    {
        return $this->client->request('GET', '/templates/'.Segment::of($idOrAlias));
    }

    /** Without html and text. */
    public function list(): array
    {
        return $this->client->request('GET', '/templates');
    }

    /** Changes the draft. Sends keep using the published version until you publish() again. Pass null to clear a field. */
    public function update(string $idOrAlias, array $change): array
    {
        return $this->client->request('PATCH', '/templates/'.Segment::of($idOrAlias), $change);
    }

    public function publish(string $idOrAlias): array
    {
        return $this->client->request('POST', '/templates/'.Segment::of($idOrAlias).'/publish');
    }

    public function duplicate(string $idOrAlias): array
    {
        return $this->client->request('POST', '/templates/'.Segment::of($idOrAlias).'/duplicate');
    }

    public function remove(string $idOrAlias): void
    {
        $this->client->request('DELETE', '/templates/'.Segment::of($idOrAlias));
    }
}
