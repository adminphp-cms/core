<?php

namespace AdminPhp\Mcp\Dev\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Description('Guides the creation of a module of the admin, from what it should hold to the page that shows it on the site.')]
class CreateModulePrompt extends Prompt
{
    protected string $name = 'create-module';

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:2000'],
        ], [
            'content.required' => 'Describe what the module should hold, e.g. "the projects of the studio, with a gallery and a client".',
        ]);

        return Response::text(<<<TEXT
            Create a module of the AdminPHP admin of this Laravel application for: {$validated['content']}

            1. Call list-modules to see the existing modules, blocks and locales, and list-field-types for the fields.
            2. Choose the name of the model (singular, e.g. Project) and its features: publishable when the items
               have their own page on the site, revisions to keep drafts of published items, translatable when the
               admin has several locales, trashable, sortable, nested, blocks for long free-form content.
               Ask me when the choice is not obvious.
            3. Call make-module with them. It writes the model, the migration and the module class.
            4. Add each field to the form() of the module, and its column to the migration (the column and cast given
               by list-field-types). List the translatable fields in the \$translatable property of the model and add
               the casts. Put secondary fields (category, dates, toggles, cover) in the sidebar with ->inSidebar().
            5. With blocks, make the missing blocks with make-block and allow them in the Blocks field.
            6. Run php artisan migrate.
            7. If the items have a page, add the route, the controller and the view of the site: query them with the
               published() scope and set \$previewView on the module to preview them in the admin.
            8. Tell me what was made and what is left to decide.
            TEXT);
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(name: 'content', description: 'What the module should hold, e.g. "the projects of the studio, with a gallery and a client".', required: true),
        ];
    }
}
