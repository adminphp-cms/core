<?php

namespace AdminPhp\Enums;

/**
 * How a text looks while it is written in the admin, close to what the site makes of it.
 */
enum TextAppearance: string
{
    case Heading = 'heading';
    case Subheading = 'subheading';
    case Quote = 'quote';
    case Caption = 'caption';
}
