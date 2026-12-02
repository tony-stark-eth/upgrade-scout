<?php

declare(strict_types=1);

namespace UpgradeScout\Pattern;

enum LanguageConstruct: string
{
    case GlobalStatement = 'global';
    case IncludeExpression = 'include';
    case InlineHtml = 'inline_html';
    case EchoOutput = 'echo';
    case ExitCall = 'exit';
    case Backticks = 'backticks';
    case EvalCall = 'eval';
}
