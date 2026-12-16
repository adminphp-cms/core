<?php

namespace AdminPhp\Mcp\Tools\Concerns;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

trait WritesContent
{
    /**
     * The `values` argument of the tools writing the fields of an item or the settings.
     */
    protected function valuesArgument(JsonSchema $schema): Type
    {
        return $schema->object()->description(<<<'TEXT'
            Values by field name, as describe-module lists the fields: fields left out are not changed.
            A translatable field takes one value per locale ({"en": "…", "fr": "…"}). A rich text field
            takes Markdown (or one Markdown text per locale). Image and file fields take media ids
            (upload-media adds an image from a URL), a browser field takes [{"type": module, "id": id}],
            a repeater a list of rows and a blocks field a list of {"type": block, "content": {…}}.
            TEXT)->required();
    }
}
