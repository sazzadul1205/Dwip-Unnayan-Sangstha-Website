// resources/js/Shared/SectionEditor/codeHighlight.js
//
// Dependency-free tokenizers that colour HTML and CSS the way VS Code's
// Dark+ theme does using CSP-safe CSS classes defined in resources/css/app.css.
// The editor paints these tokens in a <pre> behind a transparent <textarea>,
// keeping caret, selection, and native undo stack intact without inline styles.

const VOID_TAGS = new Set([
  'area',
  'base',
  'br',
  'col',
  'embed',
  'hr',
  'img',
  'input',
  'link',
  'meta',
  'param',
  'source',
  'track',
  'wbr',
]);

const NESTING_ATRULES =
  /^@(-(webkit|moz|ms|o)-)?(media|supports|layer|container|document|scope|keyframes|starting-style)\b/i;

const ENTITY_PATTERN = /(&(?:[a-zA-Z]+|#\d+|#x[0-9a-fA-F]+);)/g;
const NUMBER_PATTERN = /^[+-]?(?:\d+\.?\d*|\.\d+)(?:[a-z%]+)?$/i;

/** Index just past the `>` that closes the tag starting at `start`. */
const findTagEnd = (source, start) => {
  let quote = null;

  for (let i = start; i < source.length; i += 1) {
    const ch = source[i];

    if (quote) {
      if (ch === quote) quote = null;
      continue;
    }
    if (ch === '"' || ch === "'") {
      quote = ch;
      continue;
    }
    if (ch === '>') return i;
  }

  return -1;
};

const pushPlainWithEntities = (push, text) => {
  if (!text) return;

  let cursor = 0;
  ENTITY_PATTERN.lastIndex = 0;
  let match = ENTITY_PATTERN.exec(text);

  while (match) {
    if (match.index > cursor) {
      push('plain', text.slice(cursor, match.index));
    }
    push('entity', match[1]);
    cursor = match.index + match[1].length;
    match = ENTITY_PATTERN.exec(text);
  }

  if (cursor < text.length) {
    push('plain', text.slice(cursor));
  }
};

const tokenizeTag = (raw) => {
  const head = /^<(\/?)([A-Za-z][\w:.-]*)/.exec(raw);
  if (!head) return [{ type: 'punct', value: raw }];

  const tokens = [{ type: 'punct', value: `<${head[1]}` }, { type: 'tag', value: head[2] }];

  const body = raw.slice(head[0].length);
  const bodyEnd = body.search(/\/?>$/);
  const attrZone = bodyEnd === -1 ? body : body.slice(0, bodyEnd);
  const tail = bodyEnd === -1 ? '' : body.slice(bodyEnd);

  const attrPattern = /([^\s"'=<>`/]+)(\s*=\s*)?/g;
  let cursor = 0;
  let match = attrPattern.exec(attrZone);

  while (match) {
    if (match.index > cursor) {
      tokens.push({ type: 'plain', value: attrZone.slice(cursor, match.index) });
    }

    tokens.push({ type: 'attr', value: match[1] });

    if (match[2]) {
      tokens.push({ type: 'punct', value: match[2] });
    }

    // The value is whatever follows the `=`, whatever quote style it uses.
    const afterName = attrPattern.lastIndex;
    const quoted = /^\s*(["'])/.exec(attrZone.slice(afterName));

    if (quoted) {
      const close = attrZone.indexOf(quoted[1], afterName + quoted[0].length);
      const end = close === -1 ? attrZone.length : close + 1;
      tokens.push({ type: 'string', value: attrZone.slice(afterName, end) });
      attrPattern.lastIndex = end;
    }

    cursor = attrPattern.lastIndex;
    match = attrPattern.exec(attrZone);
  }

  if (cursor < attrZone.length) {
    tokens.push({ type: 'plain', value: attrZone.slice(cursor) });
  }
  if (tail) tokens.push({ type: 'punct', value: tail });

  return tokens;
};

export const tokenizeHtml = (source) => {
  const tokens = [];
  const push = (type, value) => {
    if (value) tokens.push({ type, value });
  };

  let i = 0;
  while (i < source.length) {
    const lt = source.indexOf('<', i);

    if (lt === -1) {
      pushPlainWithEntities(push, source.slice(i));
      break;
    }
    pushPlainWithEntities(push, source.slice(i, lt));

    if (source.startsWith('<!--', lt)) {
      const end = source.indexOf('-->', lt);
      const stop = end === -1 ? source.length : end + 3;
      push('comment', source.slice(lt, stop));
      i = stop;
      continue;
    }

    if (source.startsWith('<!', lt) || source.startsWith('<?', lt)) {
      const end = source.indexOf('>', lt);
      const stop = end === -1 ? source.length : end + 1;
      push('doctype', source.slice(lt, stop));
      i = stop;
      continue;
    }

    const tagEnd = findTagEnd(source, lt);
    if (tagEnd === -1) {
      pushPlainWithEntities(push, source.slice(lt));
      break;
    }

    tokenizeTag(source.slice(lt, tagEnd + 1)).forEach((token) => push(token.type, token.value));
    i = tagEnd + 1;
  }

  return tokens;
};

export const tokenizeCss = (source) => {
  const tokens = [];
  const push = (type, value) => {
    if (value) tokens.push({ type, value });
  };

  // Track block nesting so rules inside @media / @supports / @keyframes
  // highlight their selectors and declarations properly.
  const blockStack = [];
  let currentPrelude = '';
  let afterColon = false;
  let i = 0;

  while (i < source.length) {
    if (source.startsWith('/*', i)) {
      const end = source.indexOf('*/', i + 2);
      const stop = end === -1 ? source.length : end + 2;
      push('comment', source.slice(i, stop));
      i = stop;
      continue;
    }

    const ch = source[i];
    const inDecl = blockStack[blockStack.length - 1] === 'decl';

    if (ch === '{') {
      push('punct', ch);
      const trimmedPrelude = currentPrelude.trim();
      blockStack.push(NESTING_ATRULES.test(trimmedPrelude) ? 'nested' : 'decl');
      currentPrelude = '';
      afterColon = false;
      i += 1;
      continue;
    }

    if (ch === '}') {
      push('punct', ch);
      blockStack.pop();
      currentPrelude = '';
      afterColon = false;
      i += 1;
      continue;
    }

    if (ch === ';') {
      push('punct', ch);
      currentPrelude = '';
      afterColon = false;
      i += 1;
      continue;
    }

    if (ch === ':') {
      if (inDecl) {
        push('punct', ch);
        afterColon = true;
        i += 1;
        continue;
      }

      // Selector pseudo-class / pseudo-element (e.g. :hover, ::before, :not(...)).
      let j = i + 1;
      if (source[j] === ':') j += 1;
      while (j < source.length && /[a-zA-Z0-9_-]/.test(source[j])) j += 1;
      const pseudo = source.slice(i, j);
      push('pseudo', pseudo);
      currentPrelude += pseudo;
      i = j;
      continue;
    }

    if (ch === '(' || ch === ')' || ch === ',') {
      push('punct', ch);
      if (!inDecl) currentPrelude += ch;
      i += 1;
      continue;
    }

    if (ch === '"' || ch === "'") {
      let j = i + 1;
      while (j < source.length && source[j] !== ch) {
        if (source[j] === '\\') j += 1;
        j += 1;
      }
      const str = source.slice(i, Math.min(j + 1, source.length));
      push('string', str);
      if (!inDecl) currentPrelude += str;
      i = j + 1;
      continue;
    }

    if (/\s/.test(ch)) {
      let j = i;
      while (j < source.length && /\s/.test(source[j])) j += 1;
      const ws = source.slice(i, j);
      push('plain', ws);
      if (!inDecl) currentPrelude += ws;
      i = j;
      continue;
    }

    let j = i;
    while (j < source.length && !/[\s{}:;(),"']/.test(source[j])) j += 1;
    const word = source.slice(i, j);
    i = j;

    if (!inDecl) {
      push(word.startsWith('@') ? 'atrule' : 'selector', word);
      currentPrelude += word;
    } else if (afterColon) {
      if (source[i] === '(') push('function', word);
      else if (word.startsWith('#')) push('hex', word);
      else if (NUMBER_PATTERN.test(word)) push('number', word);
      else if (word.startsWith('!')) push('keyword', word);
      else push('value', word);
    } else {
      push(word.startsWith('--') ? 'variable' : 'property', word);
    }
  }

  return tokens;
};

const ESCAPE_LOOKUP = { '&': '&amp;', '<': '&lt;', '>': '&gt;' };
const escapeHtml = (value) => value.replace(/[&<>]/g, (ch) => ESCAPE_LOOKUP[ch]);

// VS Code Dark+ token classes (defined in resources/css/app.css).
// Using CSS classes instead of inline style="" keeps syntax colours working
// under strict production Content-Security-Policy (no 'unsafe-inline').
const TOKEN_CLASSES = {
  tag: 'code-tok-tag',
  doctype: 'code-tok-doctype',
  entity: 'code-tok-entity',
  attr: 'code-tok-attr',
  property: 'code-tok-property',
  variable: 'code-tok-variable',
  string: 'code-tok-string',
  value: 'code-tok-value',
  hex: 'code-tok-hex',
  comment: 'code-tok-comment',
  selector: 'code-tok-selector',
  pseudo: 'code-tok-pseudo',
  function: 'code-tok-function',
  number: 'code-tok-number',
  atrule: 'code-tok-atrule',
  keyword: 'code-tok-keyword',
  punct: 'code-tok-punct',
};

/**
 * Tokenize HTML/CSS into CSP-safe `<span class="code-tok-*">` markup.
 */
export const highlight = (source, language) => {
  if (!source) return '';

  const tokens = language === 'css' ? tokenizeCss(source) : tokenizeHtml(source);

  return tokens
    .map(({ type, value }) => {
      const safe = escapeHtml(value);
      const cls = TOKEN_CLASSES[type];
      return cls ? `<span class="${cls}">${safe}</span>` : safe;
    })
    .join('');
};

export { VOID_TAGS };
