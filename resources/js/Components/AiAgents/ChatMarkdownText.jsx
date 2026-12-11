import { Fragment } from 'react';

function renderInlineTokens(text, keyPrefix) {
    const tokens = [];
    const regex = /(\*\*[^*]+\*\*|`[^`]+`)/g;
    let lastIndex = 0;
    let match;

    while ((match = regex.exec(text)) !== null) {
        if (match.index > lastIndex) {
            tokens.push(text.slice(lastIndex, match.index));
        }

        const raw = match[0];
        if (raw.startsWith('**') && raw.endsWith('**')) {
            tokens.push(
                <strong key={`${keyPrefix}-b-${match.index}`} className="font-bold">
                    {raw.slice(2, -2)}
                </strong>
            );
        } else if (raw.startsWith('`') && raw.endsWith('`')) {
            tokens.push(
                <code
                    key={`${keyPrefix}-c-${match.index}`}
                    className="px-1.5 py-0.5 rounded bg-black/5 dark:bg-white/10 font-mono text-[11.5px]"
                >
                    {raw.slice(1, -1)}
                </code>
            );
        }

        lastIndex = regex.lastIndex;
    }

    if (lastIndex < text.length) {
        tokens.push(text.slice(lastIndex));
    }

    return tokens.map((part, idx) =>
        typeof part === 'string' ? <Fragment key={`${keyPrefix}-t-${idx}`}>{part}</Fragment> : part
    );
}

/**
 * Safe, lightweight Markdown renderer for AI chat messages (bold, inline code, bullet/numbered lists).
 * Uses pure React elements (no dangerouslySetInnerHTML).
 */
export default function ChatMarkdownText({ content }) {
    const raw = String(content ?? '').trim();
    if (!raw) return null;

    const lines = raw.split(/\r?\n/);
    const blocks = [];
    let currentList = null;

    const flushList = () => {
        if (currentList) {
            blocks.push(currentList);
            currentList = null;
        }
    };

    lines.forEach((line, lineIdx) => {
        const trimmed = line.trim();
        if (!trimmed) {
            flushList();
            return;
        }

        const bulletMatch = trimmed.match(/^(?:[-*•])\s+(.*)$/);
        const numberMatch = trimmed.match(/^(\d+)\.\s+(.*)$/);

        if (bulletMatch) {
            if (!currentList || currentList.type !== 'ul') {
                flushList();
                currentList = { type: 'ul', items: [], key: `ul-${lineIdx}` };
            }
            currentList.items.push(bulletMatch[1]);
            return;
        }

        if (numberMatch) {
            if (!currentList || currentList.type !== 'ol') {
                flushList();
                currentList = { type: 'ol', items: [], key: `ol-${lineIdx}` };
            }
            currentList.items.push(numberMatch[2]);
            return;
        }

        flushList();
        blocks.push({ type: 'p', text: trimmed, key: `p-${lineIdx}` });
    });

    flushList();

    return (
        <div className="space-y-1.5 font-normal">
            {blocks.map((block) => {
                if (block.type === 'ul') {
                    return (
                        <ul key={block.key} className="list-disc pl-4 space-y-1">
                            {block.items.map((item, idx) => (
                                <li key={`${block.key}-${idx}`} className="leading-snug">
                                    {renderInlineTokens(item, `${block.key}-${idx}`)}
                                </li>
                            ))}
                        </ul>
                    );
                }
                if (block.type === 'ol') {
                    return (
                        <ol key={block.key} className="list-decimal pl-4 space-y-1">
                            {block.items.map((item, idx) => (
                                <li key={`${block.key}-${idx}`} className="leading-snug">
                                    {renderInlineTokens(item, `${block.key}-${idx}`)}
                                </li>
                            ))}
                        </ol>
                    );
                }
                return (
                    <p key={block.key} className="leading-relaxed">
                        {renderInlineTokens(block.text, block.key)}
                    </p>
                );
            })}
        </div>
    );
}
