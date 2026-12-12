/**
 * ESC/POS RAW Ticket Formatter
 * Pure Node.js (Zero external dependencies)
 * Keeps raw binary ESC/POS command buffers strictly separate from text strings.
 * Supports 58mm (32 cols) and 80mm (48 cols).
 */

// Raw binary ESC/POS commands — NEVER pass through text sanitization
const CMD = {
    INIT: Buffer.from([0x1b, 0x40]),                  // ESC @
    ALIGN_LEFT: Buffer.from([0x1b, 0x61, 0x00]),      // ESC a 0
    ALIGN_CENTER: Buffer.from([0x1b, 0x61, 0x01]),    // ESC a 1
    ALIGN_RIGHT: Buffer.from([0x1b, 0x61, 0x02]),     // ESC a 2
    BOLD_ON: Buffer.from([0x1b, 0x45, 0x01]),         // ESC E 1
    BOLD_OFF: Buffer.from([0x1b, 0x45, 0x00]),        // ESC E 0
    MODE_NORMAL: Buffer.from([0x1b, 0x21, 0x00]),     // ESC ! 0  (Font A normal)
    MODE_BOLD: Buffer.from([0x1b, 0x21, 0x08]),       // ESC ! 8  (Bold)
    MODE_DOUBLE_H: Buffer.from([0x1b, 0x21, 0x18]),   // ESC ! 24 (Bold + 2x height, full width cols)
    MODE_DOUBLE_WH: Buffer.from([0x1b, 0x21, 0x38]),  // ESC ! 56 (Bold + 2x height + 2x width = half cols)
    CUT_PARTIAL: Buffer.from([0x1d, 0x56, 0x42, 0x00]), // GS V 66 0
};

/**
 * Strip accents/diacritics and non-ASCII symbols so generic thermal printers
 * never render mojibake like FIL« / OR«GANO regardless of active codepage.
 */
function cleanAscii(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u2018\u2019]/g, "'")
        .replace(/[\u201C\u201D]/g, '"')
        .replace(/\u2014/g, '--')
        .replace(/\u2013/g, '-')
        .replace(/\u2022/g, '*')
        .replace(/[\u26A0\uFE0F\u274C\u2705]/g, '')
        .replace(/[\r\n\t]+/g, ' ')
        .replace(/[^\x20-\x7E]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, 280);
}

function cleanAsciiPreserveLead(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u2018\u2019]/g, "'")
        .replace(/[\u201C\u201D]/g, '"')
        .replace(/\u2014/g, '--')
        .replace(/\u2013/g, '-')
        .replace(/\u2022/g, '*')
        .replace(/[\u26A0\uFE0F\u274C\u2705]/g, '')
        .replace(/[^\x20-\x7E\n]/g, ' ');
}

function textBuf(str) {
    return Buffer.from(cleanAsciiPreserveLead(str), 'ascii');
}

function pushText(chunks, str) {
    chunks.push(textBuf(str));
}

function pushLine(chunks, str = '') {
    chunks.push(textBuf(str + '\n'));
}

/**
 * Word wrap cleaned text cleanly within maxWidth columns without mid-word breaks.
 */
function wrapLines(rawText, maxWidth) {
    const cleaned = cleanAscii(rawText);
    if (!cleaned) return [];

    const out = [];
    const paragraphs = cleaned.split('\n');

    for (const para of paragraphs) {
        const words = para.trim().split(/\s+/).filter(Boolean);
        if (words.length === 0) continue;

        let current = '';
        for (const word of words) {
            if (!current) {
                if (word.length <= maxWidth) {
                    current = word;
                } else {
                    for (let idx = 0; idx < word.length; idx += maxWidth) {
                        const slice = word.slice(idx, idx + maxWidth);
                        if (slice.length === maxWidth && idx + maxWidth < word.length) {
                            out.push(slice);
                        } else {
                            current = slice;
                        }
                    }
                }
            } else if (current.length + 1 + word.length <= maxWidth) {
                current += ' ' + word;
            } else {
                out.push(current);
                if (word.length <= maxWidth) {
                    current = word;
                } else {
                    current = '';
                    for (let idx = 0; idx < word.length; idx += maxWidth) {
                        const slice = word.slice(idx, idx + maxWidth);
                        if (slice.length === maxWidth && idx + maxWidth < word.length) {
                            out.push(slice);
                        } else {
                            current = slice;
                        }
                    }
                }
            }
        }
        if (current) {
            out.push(current);
        }
    }

    return out;
}

/**
 * Wrap text with a prefix on the first line and matching indentation on subsequent lines.
 */
function wrapWithIndent(prefix, rawText, maxWidth) {
    const cleanPrefix = cleanAsciiPreserveLead(prefix);
    const cleanBody = cleanAscii(rawText).replace(/\s+/g, ' ');
    if (!cleanBody) return [];

    const firstWidth = Math.max(8, maxWidth - cleanPrefix.length);
    const indent = ' '.repeat(cleanPrefix.length);
    const wrapped = wrapLines(cleanBody, firstWidth);

    return wrapped.map((line, idx) => (idx === 0 ? cleanPrefix + line : indent + line));
}

/**
 * Pad left and right text strictly within `width` columns (never overflows onto next line).
 */
function padLine(rawLeft, rawRight, width) {
    let left = cleanAscii(rawLeft).replace(/\s+/g, ' ');
    let right = cleanAscii(rawRight).replace(/\s+/g, ' ');

    if (right.length >= width) {
        return right.slice(0, width);
    }

    const maxLeft = Math.max(0, width - right.length - 1);
    if (left.length > maxLeft) {
        left = left.slice(0, maxLeft);
    }

    const spaces = Math.max(1, width - left.length - right.length);
    return left + ' '.repeat(spaces) + right;
}

/**
 * Normalize customer name so "MESA 1" is not repeated twice.
 */
function shouldShowCustomer(customerName, tableName) {
    const cust = cleanAscii(customerName).toUpperCase().replace(/\s+/g, ' ');
    if (!cust || cust === 'CLIENTE' || cust === 'BALCAO') return false;

    const tbl = cleanAscii(tableName).toUpperCase().replace(/\s+/g, ' ');
    if (!tbl) return true;

    const bareTbl = tbl.replace(/^MESA\s+/i, '').trim();
    return cust !== tbl && cust !== `MESA ${bareTbl}` && cust !== bareTbl;
}

function formatMoney(value) {
    return `R$ ${Number(value || 0).toFixed(2).replace('.', ',')}`;
}

function resolveDeliveryData(payload) {
    const isDelivery = payload.order_type === 'delivery'
        || cleanAscii(payload.fulfillment_label || payload.table_name || '').toUpperCase() === 'TELE'
        || Boolean(payload.delivery?.address || payload.delivery_address);

    if (!isDelivery) return null;

    const address = cleanAscii(payload.delivery?.address || payload.delivery_address || '');
    const complement = cleanAscii(payload.delivery?.complement || payload.delivery_complement || '');
    const neighborhood = cleanAscii(payload.delivery?.neighborhood || payload.neighborhood || '');

    if (!address && !complement && !neighborhood) return null;

    return { address, complement, neighborhood };
}

function appendTotalsSection(chunks, payload, cols, divider, dashDivider, is58, doubleWidthTotal = false) {
    const items = Array.isArray(payload.items) ? payload.items : [];
    const beverages = Array.isArray(payload.beverages) ? payload.beverages : [];
    const computedItemsSum = [...items, ...beverages].reduce((acc, it) => acc + Number(it.subtotal ?? (Number(it.unit_price || 0) * Number(it.quantity || 1))), 0);

    const deliveryFee = Number(payload.delivery_fee || 0);
    const serviceFee = Number(payload.service_fee || 0);
    const discount = Number(payload.discount ?? payload.discount_amount ?? 0);
    const cashbackUsed = Number(payload.cashback_used || 0);
    const totalVal = payload.total !== undefined && payload.total !== null
        ? Number(payload.total)
        : Math.max(0, computedItemsSum + deliveryFee + serviceFee - discount - cashbackUsed);
    const subtotalVal = payload.subtotal !== undefined && payload.subtotal !== null
        ? Number(payload.subtotal)
        : (computedItemsSum > 0 ? computedItemsSum : totalVal);

    if (deliveryFee > 0 || serviceFee > 0 || discount > 0 || cashbackUsed > 0) {
        chunks.push(CMD.ALIGN_LEFT);
        pushLine(chunks, padLine('SUBTOTAL', formatMoney(subtotalVal), cols));
        if (deliveryFee > 0) {
            pushLine(chunks, padLine('TAXA ENTREGA', formatMoney(deliveryFee), cols));
        }
        if (serviceFee > 0) {
            pushLine(chunks, padLine('TAXA SERVICO', formatMoney(serviceFee), cols));
        }
        if (discount > 0) {
            pushLine(chunks, padLine('DESCONTO', `-${formatMoney(discount)}`, cols));
        }
        if (cashbackUsed > 0) {
            pushLine(chunks, padLine('CASHBACK', `-${formatMoney(cashbackUsed)}`, cols));
        }
        pushLine(chunks, dashDivider);
    }

    chunks.push(CMD.ALIGN_LEFT, doubleWidthTotal ? CMD.MODE_DOUBLE_WH : CMD.MODE_BOLD);
    pushLine(chunks, padLine('TOTAL', formatMoney(totalVal), doubleWidthTotal ? (is58 ? 16 : 24) : cols));
    chunks.push(CMD.MODE_NORMAL, CMD.BOLD_OFF);
    pushLine(chunks, divider);
}

function appendMotoboyStub(chunks, payload, cols, divider) {
    const delivery = resolveDeliveryData(payload);
    if (!delivery) return;

    const shortCode = '#' + cleanAscii(payload.short_code || String(payload.order_id || '').slice(0, 5)).toUpperCase();
    const totalVal = Number(payload.total || 0);
    const changeVal = Number(payload.change_amount || 0);
    const tearLabel = cols <= 32 ? '- - - DESTACAR MOTOBOY - - -' : '- - - - - - DESTACAR MOTOBOY - - - - - -';

    pushText(chunks, '\n');
    chunks.push(CMD.ALIGN_CENTER, CMD.BOLD_ON);
    pushLine(chunks, tearLabel);
    chunks.push(CMD.ALIGN_LEFT);
    pushLine(chunks, padLine(`PEDIDO ${shortCode}`, 'TELE', cols));
    chunks.push(CMD.BOLD_OFF);

    if (payload.customer_name) {
        for (const line of wrapWithIndent('CLIENTE: ', String(payload.customer_name).toUpperCase(), cols)) {
            pushLine(chunks, line);
        }
    }
    if (payload.customer_phone) {
        for (const line of wrapWithIndent('FONE: ', String(payload.customer_phone), cols)) {
            pushLine(chunks, line);
        }
    }

    chunks.push(CMD.BOLD_ON);
    if (payload.is_paid) {
        const paidLabel = cleanAscii(payload.payment_status_label || 'PAGO').toUpperCase();
        for (const line of wrapWithIndent('PGTO: ', paidLabel, cols)) {
            pushLine(chunks, line);
        }
    } else {
        pushLine(chunks, padLine('COBRAR NA ENTREGA:', formatMoney(totalVal), cols));
        if (payload.payment_status_label) {
            for (const line of wrapWithIndent('STATUS: ', String(payload.payment_status_label).toUpperCase(), cols)) {
                pushLine(chunks, line);
            }
        }
    }
    chunks.push(CMD.BOLD_OFF);

    if (changeVal > 0) {
        pushLine(chunks, padLine('TROCO P/:', formatMoney(changeVal), cols));
    }
    if (delivery.address) {
        chunks.push(CMD.BOLD_ON);
        for (const line of wrapWithIndent('END: ', delivery.address.toUpperCase(), cols)) {
            pushLine(chunks, line);
        }
        chunks.push(CMD.BOLD_OFF);
    }
    if (delivery.complement) {
        for (const line of wrapWithIndent('COMPL: ', delivery.complement.toUpperCase(), cols)) {
            pushLine(chunks, line);
        }
    }
    if (delivery.neighborhood) {
        for (const line of wrapWithIndent('BAIRRO: ', delivery.neighborhood.toUpperCase(), cols)) {
            pushLine(chunks, line);
        }
    }

    pushLine(chunks, divider);
}

/**
 * Format Kitchen Comanda
 */
export function formatKitchenTicket(payload, paperWidth = '58mm') {
    const is58 = paperWidth === '58mm';
    const cols = is58 ? 32 : 48;
    const divider = '='.repeat(cols);
    const dashDivider = '-'.repeat(cols);

    const chunks = [];
    chunks.push(CMD.INIT);

    // Header: COZINHA
    chunks.push(CMD.ALIGN_CENTER, CMD.MODE_DOUBLE_WH);
    pushLine(chunks, 'COZINHA');
    chunks.push(CMD.MODE_NORMAL);

    // Short code & Fulfillment / Table
    const shortCode = '#' + cleanAscii(payload.short_code || String(payload.order_id || '').slice(0, 5)).toUpperCase();
    const fulfillmentLabel = cleanAscii(payload.fulfillment_label || payload.table_name || 'BALCAO').toUpperCase();
    chunks.push(CMD.ALIGN_LEFT, CMD.MODE_BOLD);
    pushLine(chunks, padLine(shortCode, fulfillmentLabel, cols));
    chunks.push(CMD.MODE_NORMAL);

    // Timestamp centered
    const timeStr = cleanAscii(`${payload.date || ''} ${payload.created_at || ''}`);
    if (timeStr) {
        chunks.push(CMD.ALIGN_CENTER);
        pushLine(chunks, timeStr);
    }

    // Customer, Phone, Type & Payment Status block
    const showCust = shouldShowCustomer(payload.customer_name, fulfillmentLabel);
    const hasPhone = Boolean(payload.customer_phone);
    const hasPaymentStatus = Boolean(payload.payment_status_label);
    const changeVal = Number(payload.change_amount || 0);

    if (payload.is_online || showCust || hasPhone || hasPaymentStatus) {
        chunks.push(CMD.ALIGN_LEFT);
        pushLine(chunks, dashDivider);
        chunks.push(CMD.BOLD_ON);
        pushLine(chunks, `TIPO: ${fulfillmentLabel}`);
        if (showCust) {
            for (const line of wrapWithIndent('CLIENTE: ', String(payload.customer_name).toUpperCase(), cols)) {
                pushLine(chunks, line);
            }
        }
        chunks.push(CMD.BOLD_OFF);
        if (hasPhone) {
            for (const line of wrapWithIndent('FONE: ', String(payload.customer_phone), cols)) {
                pushLine(chunks, line);
            }
        }
        if (hasPaymentStatus) {
            chunks.push(CMD.BOLD_ON);
            for (const line of wrapWithIndent('STATUS: ', String(payload.payment_status_label).toUpperCase(), cols)) {
                pushLine(chunks, line);
            }
            chunks.push(CMD.BOLD_OFF);
        }
        if (changeVal > 0) {
            pushLine(chunks, padLine('TROCO P/:', formatMoney(changeVal), cols));
        }
    }

    chunks.push(CMD.ALIGN_LEFT);
    pushLine(chunks, divider);

    // Items (Kitchen)
    const items = Array.isArray(payload.items) ? payload.items : [];
    for (const item of items) {
        chunks.push(CMD.ALIGN_LEFT, CMD.MODE_DOUBLE_H);
        const qtyPrefix = `${item.quantity || 1}x `;
        const itemName = cleanAscii(item.name || 'ITEM').toUpperCase();
        for (const line of wrapLines(`${qtyPrefix}${itemName}`, cols)) {
            pushLine(chunks, line);
        }
        chunks.push(CMD.MODE_NORMAL, CMD.BOLD_OFF);

        const itemTotal = Number(item.subtotal ?? (Number(item.unit_price || 0) * Number(item.quantity || 1)));
        if (itemTotal > 0) {
            chunks.push(CMD.BOLD_ON);
            pushLine(chunks, padLine('  Valor:', formatMoney(itemTotal), cols));
            chunks.push(CMD.BOLD_OFF);
        }

        // Flavors (grouped so e.g. [A, A, B] prints "2/3 A" + "1/3 B")
        const flavors = Array.isArray(item.flavor_names) ? item.flavor_names.filter(Boolean) : [];
        if (flavors.length > 0) {
            const groupedFlavors = [];
            const seenFlavors = new Map();
            for (const rawFlavor of flavors) {
                const label = String(rawFlavor).trim();
                const key = label.toLowerCase();
                if (seenFlavors.has(key)) {
                    seenFlavors.get(key).count += 1;
                } else {
                    const entry = { name: label, count: 1 };
                    seenFlavors.set(key, entry);
                    groupedFlavors.push(entry);
                }
            }
            chunks.push(CMD.BOLD_ON);
            for (const entry of groupedFlavors) {
                const prefix = entry.count === flavors.length ? '  * ' : `  * ${entry.count}/${flavors.length} `;
                for (const line of wrapWithIndent(prefix, entry.name.toUpperCase(), cols)) {
                    pushLine(chunks, line);
                }
            }
            chunks.push(CMD.BOLD_OFF);
        }

        // Notes box (single clean top/bottom border per item)
        if (item.notes) {
            const noteLines = [];
            const noteParts = String(item.notes).split('|').map(n => n.trim()).filter(Boolean);
            for (const rawNote of noteParts) {
                const stripped = cleanAscii(rawNote)
                    .replace(/^obs:\s*/i, '')
                    .replace(/\s+/g, ' ')
                    .trim();
                if (!stripped) continue;

                const isExclusion = /\b(sem|retirar)\b|(?:^|[\s:])s\//i.test(stripped);
                const prefix = isExclusion ? 'RETIRAR: ' : 'OBS: ';
                const noteBody = stripped.replace(/^(retirar|obs):\s*/i, '');
                for (const line of wrapWithIndent(prefix, noteBody.toUpperCase(), cols - 2)) {
                    noteLines.push(` ${line}`);
                }
            }

            if (noteLines.length > 0) {
                chunks.push(CMD.BOLD_ON);
                pushLine(chunks, dashDivider);
                for (const line of noteLines) {
                    pushLine(chunks, line);
                }
                chunks.push(CMD.BOLD_OFF);
            }
        }

        pushLine(chunks, dashDivider);
    }

    // Online Beverages sub-block (included for Tele / Retirada so expedition & totals match 100%)
    const beverages = Array.isArray(payload.beverages) ? payload.beverages : [];
    if (beverages.length > 0) {
        chunks.push(CMD.ALIGN_LEFT, CMD.BOLD_ON);
        pushLine(chunks, 'BEBIDAS (CONFERENCIA):');
        chunks.push(CMD.BOLD_OFF);
        for (const bev of beverages) {
            const qtyName = `${bev.quantity || 1}x ${cleanAscii(bev.name || 'BEBIDA').toUpperCase()}`;
            const bevTotal = formatMoney(bev.subtotal ?? (Number(bev.unit_price || 0) * Number(bev.quantity || 1)));
            chunks.push(CMD.BOLD_ON);
            if (qtyName.length + 1 + bevTotal.length <= cols) {
                pushLine(chunks, padLine(qtyName, bevTotal, cols));
            } else {
                for (const line of wrapLines(qtyName, cols)) {
                    pushLine(chunks, line);
                }
                pushLine(chunks, padLine('', bevTotal, cols));
            }
            chunks.push(CMD.BOLD_OFF);
            if (bev.notes) {
                const cleanNotes = cleanAscii(String(bev.notes).replace(/\|/g, ', '));
                if (cleanNotes) {
                    for (const line of wrapWithIndent('  Obs: ', cleanNotes, cols)) {
                        pushLine(chunks, line);
                    }
                }
            }
        }
        pushLine(chunks, dashDivider);
    }

    // Order-level notes
    if (payload.order_notes) {
        const cleanOrderNotes = cleanAscii(String(payload.order_notes).replace(/\|/g, ', '));
        if (cleanOrderNotes) {
            chunks.push(CMD.BOLD_ON);
            for (const line of wrapWithIndent('OBS PEDIDO: ', cleanOrderNotes.toUpperCase(), cols)) {
                pushLine(chunks, line);
            }
            chunks.push(CMD.BOLD_OFF);
            pushLine(chunks, dashDivider);
        }
    }

    // Financial totals on ALL kitchen comandas
    appendTotalsSection(chunks, payload, cols, divider, dashDivider, is58, false);

    // Footer
    chunks.push(CMD.ALIGN_CENTER, CMD.BOLD_ON);
    pushLine(chunks, 'FIM DO PEDIDO');
    chunks.push(CMD.BOLD_OFF, CMD.ALIGN_LEFT);
    pushLine(chunks, divider);

    // Detachable delivery address stub LAST for motoboy
    appendMotoboyStub(chunks, payload, cols, divider);

    // Paper feed and cut
    pushText(chunks, '\n\n\n\n');
    chunks.push(CMD.CUT_PARTIAL);

    return Buffer.concat(chunks);
}

/**
 * Format Table Bill / Conference Receipt
 */
export function formatBillTicket(payload, paperWidth = '58mm') {
    const is58 = paperWidth === '58mm';
    const cols = is58 ? 32 : 48;
    const divider = '='.repeat(cols);
    const dashDivider = '-'.repeat(cols);

    const chunks = [];
    chunks.push(CMD.INIT);

    // Header
    chunks.push(CMD.ALIGN_CENTER, CMD.MODE_DOUBLE_H);
    const headerTitle = cleanAscii(payload.store_header_1 || payload.store_name || 'PEDIDO FEITO').toUpperCase();
    for (const line of wrapLines(headerTitle, cols)) {
        pushLine(chunks, line);
    }
    chunks.push(CMD.MODE_NORMAL, CMD.BOLD_OFF);

    if (payload.store_header_2) {
        for (const line of wrapLines(String(payload.store_header_2), cols)) {
            pushLine(chunks, line);
        }
    }
    if (payload.cnpj) {
        pushLine(chunks, `CNPJ: ${cleanAscii(payload.cnpj)}`);
    }
    const timeStr = cleanAscii(`${payload.date || ''} ${payload.time || ''}`);
    if (timeStr) {
        pushLine(chunks, timeStr);
    }

    chunks.push(CMD.ALIGN_LEFT);
    pushLine(chunks, divider);

    // Identification (Type, Code, Customer, Phone, Payment Status — Address moved to bottom!)
    const tableName = cleanAscii(payload.fulfillment_label || payload.table_name || 'CONFERENCIA').toUpperCase();
    const shortCode = '#' + cleanAscii(payload.short_code || '').toUpperCase();
    chunks.push(CMD.BOLD_ON);
    pushLine(chunks, padLine(tableName, shortCode === '#' ? '' : shortCode, cols));
    chunks.push(CMD.BOLD_OFF);

    if (shouldShowCustomer(payload.customer_name, tableName)) {
        for (const line of wrapWithIndent('Cliente: ', String(payload.customer_name), cols)) {
            pushLine(chunks, line);
        }
    }
    if (payload.customer_phone) {
        for (const line of wrapWithIndent('Tel: ', String(payload.customer_phone), cols)) {
            pushLine(chunks, line);
        }
    }
    if (payload.payment_status_label) {
        chunks.push(CMD.BOLD_ON);
        for (const line of wrapWithIndent('Status: ', String(payload.payment_status_label).toUpperCase(), cols)) {
            pushLine(chunks, line);
        }
        chunks.push(CMD.BOLD_OFF);
    }
    if (Number(payload.change_amount || 0) > 0) {
        pushLine(chunks, padLine('Troco p/:', formatMoney(payload.change_amount), cols));
    }
    pushLine(chunks, dashDivider);

    // Columns header
    chunks.push(CMD.BOLD_ON);
    pushLine(chunks, padLine(is58 ? 'QTD ITEM' : 'QTD ITEM / DESCRICAO', 'SUBTOTAL', cols));
    chunks.push(CMD.BOLD_OFF);
    pushLine(chunks, dashDivider);

    // Items
    const items = Array.isArray(payload.items) ? payload.items : [];
    for (const item of items) {
        chunks.push(CMD.ALIGN_LEFT);
        const qtyName = `${item.quantity || 1}x ${cleanAscii(item.name || 'ITEM').toUpperCase()}`.replace(/\s+/g, ' ');
        const total = formatMoney(item.subtotal ?? (Number(item.unit_price || 0) * Number(item.quantity || 1)));

        chunks.push(CMD.BOLD_ON);
        if (qtyName.length + 1 + total.length <= cols) {
            pushLine(chunks, padLine(qtyName, total, cols));
        } else {
            for (const line of wrapLines(qtyName, cols)) {
                pushLine(chunks, line);
            }
            pushLine(chunks, padLine('', total, cols));
        }
        chunks.push(CMD.BOLD_OFF);

        // Flavors (grouped so e.g. [A, A, B] prints "2/3 A" + "1/3 B")
        const flavors = Array.isArray(item.flavor_names) ? item.flavor_names.filter(Boolean) : [];
        if (flavors.length > 0) {
            const groupedFlavors = [];
            const seenFlavors = new Map();
            for (const rawFlavor of flavors) {
                const label = String(rawFlavor).trim();
                const key = label.toLowerCase();
                if (seenFlavors.has(key)) {
                    seenFlavors.get(key).count += 1;
                } else {
                    const entry = { name: label, count: 1 };
                    seenFlavors.set(key, entry);
                    groupedFlavors.push(entry);
                }
            }
            for (const entry of groupedFlavors) {
                const prefix = entry.count === flavors.length ? '  * ' : `  * ${entry.count}/${flavors.length} `;
                for (const line of wrapWithIndent(prefix, entry.name.toUpperCase(), cols)) {
                    pushLine(chunks, line);
                }
            }
        }

        // Notes
        if (item.notes) {
            const cleanNotes = cleanAscii(String(item.notes).replace(/\|/g, ', ')).replace(/\s+/g, ' ');
            if (cleanNotes) {
                for (const line of wrapWithIndent('  Obs: ', cleanNotes, cols)) {
                    pushLine(chunks, line);
                }
            }
        }
    }

    if (payload.notes) {
        const cleanOrderNotes = cleanAscii(String(payload.notes).replace(/\|/g, ', ')).replace(/\s+/g, ' ');
        if (cleanOrderNotes) {
            pushLine(chunks, dashDivider);
            for (const line of wrapWithIndent('Obs Pedido: ', cleanOrderNotes, cols)) {
                pushLine(chunks, line);
            }
        }
    }

    pushLine(chunks, divider);

    // Totals (double width grand total)
    appendTotalsSection(chunks, payload, cols, divider, dashDivider, is58, true);

    // Footer
    chunks.push(CMD.ALIGN_CENTER, CMD.BOLD_ON);
    pushLine(chunks, payload.is_order_bill ? 'CONFERENCIA DE PEDIDO' : 'CONFERENCIA DE MESA');
    pushLine(chunks, '*** NAO E DOCUMENTO FISCAL ***');
    chunks.push(CMD.BOLD_OFF);

    if (payload.footer_msg) {
        pushText(chunks, '\n');
        for (const line of wrapLines(String(payload.footer_msg), cols)) {
            pushLine(chunks, line);
        }
    }

    // Detachable delivery address stub LAST for motoboy
    appendMotoboyStub(chunks, payload, cols, divider);

    chunks.push(CMD.ALIGN_LEFT);
    pushText(chunks, '\n\n\n\n');
    chunks.push(CMD.CUT_PARTIAL);

    return Buffer.concat(chunks);
}

/**
 * Format Test Ticket
 */
export function formatTestTicket(payload, paperWidth = '58mm') {
    const is58 = paperWidth === '58mm';
    const cols = is58 ? 32 : 48;
    const divider = '='.repeat(cols);

    const chunks = [];
    chunks.push(CMD.INIT);

    chunks.push(CMD.ALIGN_CENTER, CMD.MODE_DOUBLE_H);
    pushLine(chunks, 'TESTE DE IMPRESSAO');
    chunks.push(CMD.MODE_NORMAL, CMD.BOLD_ON);
    for (const line of wrapLines(String(payload.target_label || 'AGENTE LOCAL'), cols)) {
        pushLine(chunks, line);
    }
    chunks.push(CMD.BOLD_OFF, CMD.ALIGN_LEFT);
    pushLine(chunks, divider);

    for (const line of wrapLines(`Data: ${cleanAscii(payload.time || new Date().toLocaleString())}`, cols)) {
        pushLine(chunks, line);
    }
    for (const line of wrapLines(`Bobina: ${cleanAscii(paperWidth)} (${cols} col)`, cols)) {
        pushLine(chunks, line);
    }
    pushLine(chunks, divider);

    chunks.push(CMD.ALIGN_CENTER, CMD.BOLD_ON);
    pushLine(chunks, 'IMPRESSAO 100% AUTOMATICA!');
    chunks.push(CMD.BOLD_OFF);
    pushLine(chunks, 'Agente Local conectado via API.');
    chunks.push(CMD.ALIGN_LEFT);
    pushLine(chunks, divider);

    pushText(chunks, '\n\n\n\n');
    chunks.push(CMD.CUT_PARTIAL);

    return Buffer.concat(chunks);
}
