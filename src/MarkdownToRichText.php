<?php

namespace AdminPhp;

use AdminPhp\Fields\RichText;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Block\ThematicBreak;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\Strikethrough\Strikethrough;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Turns Markdown into the Tiptap document stored by a RichText field, so that code (a seeder,
 * a factory) and AI clients can write rich text the way they write everywhere else. Only what the field's toolbar offers
 * is kept: a heading becomes a paragraph when headings are off, a dropped mark keeps its text.
 * Code blocks and images have no tool: their text is kept, as code or as the image's description.
 */
class MarkdownToRichText
{
    /**
     * @var array<int, string>
     */
    protected array $tools = RichText::TOOLS;

    /**
     * @param  array<int, string>  $tools  The tools of the field's toolbar.
     * @return array{type: string, content: array<int, array<string, mixed>>}
     */
    public function convert(string $markdown, array $tools = RichText::TOOLS): array
    {
        $this->tools = $tools;

        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new StrikethroughExtension);

        $document = (new MarkdownParser($environment))->parse($markdown);

        return ['type' => 'doc', 'content' => $this->blocks($document)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function blocks(Node $parent): array
    {
        $blocks = [];

        foreach ($parent->children() as $child) {
            $blocks = [...$blocks, ...$this->block($child)];
        }

        return $blocks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function block(Node $node): array
    {
        return match (true) {
            $node instanceof Paragraph => $this->paragraph($this->inlines($node)),
            $node instanceof Heading => $this->heading($node),
            $node instanceof ListBlock => $this->list($node),
            $node instanceof BlockQuote => $this->allows('blockquote')
                ? [['type' => 'blockquote', 'content' => $this->blocks($node)]]
                : $this->blocks($node),
            $node instanceof ThematicBreak => $this->allows('horizontalRule') ? [['type' => 'horizontalRule']] : [],
            $node instanceof FencedCode, $node instanceof IndentedCode => $this->paragraph($this->lines($node->getLiteral(), $this->allows('code') ? [['type' => 'code']] : [])),
            $node instanceof HtmlBlock => $this->paragraph($this->lines(strip_tags($node->getLiteral()))),
            default => $this->blocks($node),
        };
    }

    /**
     * The editor offers h2 and h3, the page title being the h1: # and ## become h2, the rest h3.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function heading(Heading $heading): array
    {
        if (! $this->allows('heading')) {
            return $this->paragraph($this->inlines($heading));
        }

        $content = $this->inlines($heading);

        return $content === [] ? [] : [[
            'type' => 'heading',
            'attrs' => ['level' => $heading->getLevel() <= 2 ? 2 : 3],
            'content' => $content,
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function list(ListBlock $list): array
    {
        $isOrdered = $list->getListData()->type === ListBlock::TYPE_ORDERED;
        $type = $isOrdered ? 'orderedList' : 'bulletList';

        $items = [];

        foreach ($list->children() as $item) {
            if ($item instanceof ListItem) {
                $items[] = ['type' => 'listItem', 'content' => $this->blocks($item) ?: [['type' => 'paragraph']]];
            }
        }

        if (! $this->allows($type)) {
            return array_merge(...array_column($items, 'content'));
        }

        $start = $list->getListData()->start;

        return [[
            'type' => $type,
            ...($isOrdered && $start !== null && $start !== 1 ? ['attrs' => ['start' => $start]] : []),
            'content' => $items,
        ]];
    }

    /**
     * @param  array<int, array<string, mixed>>  $content
     * @return array<int, array<string, mixed>>
     */
    protected function paragraph(array $content): array
    {
        return $content === [] ? [] : [['type' => 'paragraph', 'content' => $content]];
    }

    /**
     * The text nodes of a block, with the marks of the inlines around them.
     *
     * @param  array<int, array<string, mixed>>  $marks
     * @return array<int, array<string, mixed>>
     */
    protected function inlines(Node $parent, array $marks = []): array
    {
        $nodes = [];

        foreach ($parent->children() as $child) {
            $nodes = [...$nodes, ...$this->inline($child, $marks)];
        }

        return $nodes;
    }

    /**
     * @param  array<int, array<string, mixed>>  $marks
     * @return array<int, array<string, mixed>>
     */
    protected function inline(Node $node, array $marks): array
    {
        return match (true) {
            $node instanceof Text => $this->text($node->getLiteral(), $marks),
            $node instanceof Code => $this->text($node->getLiteral(), $this->mark($marks, 'code')),
            $node instanceof Strong => $this->inlines($node, $this->mark($marks, 'bold')),
            $node instanceof Emphasis => $this->inlines($node, $this->mark($marks, 'italic')),
            $node instanceof Strikethrough => $this->inlines($node, $this->mark($marks, 'strike')),
            $node instanceof Link => $this->inlines($node, $this->mark($marks, 'link', ['href' => $node->getUrl()])),
            $node instanceof Image => $this->inlines($node, $marks),
            $node instanceof Newline => $node->getType() === Newline::HARDBREAK ? [['type' => 'hardBreak']] : $this->text(' ', $marks),
            $node instanceof HtmlInline => [],
            default => $this->inlines($node, $marks),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $marks
     * @return array<int, array<string, mixed>>
     */
    protected function text(string $text, array $marks): array
    {
        if ($text === '') {
            return [];
        }

        return [['type' => 'text', 'text' => $text, ...($marks !== [] ? ['marks' => $marks] : [])]];
    }

    /**
     * Text over several lines, each line break kept as a hard break.
     *
     * @param  array<int, array<string, mixed>>  $marks
     * @return array<int, array<string, mixed>>
     */
    protected function lines(string $text, array $marks = []): array
    {
        $nodes = [];

        foreach (explode("\n", rtrim($text, "\n")) as $index => $line) {
            if ($index > 0) {
                $nodes[] = ['type' => 'hardBreak'];
            }

            $nodes = [...$nodes, ...$this->text($line, $marks)];
        }

        return $nodes;
    }

    /**
     * The marks with one more, when the toolbar offers it.
     *
     * @param  array<int, array<string, mixed>>  $marks
     * @param  array<string, mixed>  $attributes
     * @return array<int, array<string, mixed>>
     */
    protected function mark(array $marks, string $type, array $attributes = []): array
    {
        if (! $this->allows($type) || in_array($type, array_column($marks, 'type'), true)) {
            return $marks;
        }

        return [...$marks, ['type' => $type, ...($attributes !== [] ? ['attrs' => $attributes] : [])]];
    }

    protected function allows(string $tool): bool
    {
        return in_array($tool, $this->tools, true);
    }
}
