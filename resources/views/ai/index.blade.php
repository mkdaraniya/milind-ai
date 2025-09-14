@extends('layouts.app')

@section('styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-okaidia.min.css" />
    <style>
        /* (your existing styles) */
        .chat-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 1rem;
            height: calc(100vh - 100px);
        }

        .sidebar {
            border-right: 1px solid #ddd;
            padding: 1rem;
            overflow-y: auto;
            background-color: #f8f9fa;
        }

        .conversation {
            padding: 1rem;
            overflow-y: auto;
        }

        .history-item {
            cursor: pointer;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            border: 1px solid #e9ecef;
            background-color: white;
            transition: all 0.2s ease;
        }

        .history-item:hover {
            background-color: #e3f2fd;
            border-color: #2196f3;
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .history-item.active {
            background-color: #e3f2fd;
            border-color: #2196f3;
        }

        .ai-card {
            border: none;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
            border-radius: 12px;
            overflow: hidden;
        }

        .ai-card .card-body {
            padding: 1.5rem;
        }

        .ai-card pre {
            border-radius: 6px;
            background: #1e1e1e;
            color: #f8f8f2;
            padding: 15px;
            overflow-x: auto;
            margin: 0.5rem 0;
        }

        .user-section {
            background-color: #f8f9fa;
            border-right: 2px solid #007bff;
            padding: 1rem;
            border-radius: 8px 0 0 8px;
        }

        .ai-section {
            background-color: #ffffff;
            padding: 1rem;
            border-radius: 0 8px 8px 0;
        }

        .copy-btn {
            border: 1px solid #28a745;
            color: #28a745;
            transition: all 0.2s ease;
        }

        .copy-btn:hover {
            background-color: #28a745;
            color: white;
        }

        .typing-indicator {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: #6c757d;
            font-style: italic;
        }

        .typing-dots {
            display: inline-flex;
            gap: 2px;
        }

        .typing-dots span {
            width: 4px;
            height: 4px;
            border-radius: 50%;
            background-color: #6c757d;
            animation: typing 1.4s infinite ease-in-out both;
        }

        @keyframes typing {

            0%,
            80%,
            100% {
                transform: scale(0);
            }

            40% {
                transform: scale(1);
            }
        }

        /* code card */
        .ai-code-card {
            border-radius: 8px;
            overflow: hidden;
            margin: 0.5rem 0;
            border: 1px solid rgba(0, 0, 0, 0.06);
            background: #0f1724;
            color: #e6eef6;
            box-shadow: 0 4px 14px rgba(2, 6, 23, 0.25);
        }

        .ai-code-card .code-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 12px;
            background: rgba(255, 255, 255, 0.03);
            font-size: 12px;
            color: #cfe8ff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.03);
        }

        .ai-code-card .code-lang {
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        .ai-code-card pre {
            margin: 0;
            padding: 12px;
            background: transparent;
            color: inherit;
            overflow-x: auto;
        }
    </style>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div>
                <h1 class="mb-0">🤖 Milind AI</h1>
                <small class="text-muted">Your intelligent assistant</small>
            </div>
            <button id="clearHistory" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash"></i> Clear History</button>
        </div>

        <div class="chat-container">
            <div class="sidebar">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h5 class="mb-0">💬 Chat History</h5>
                    <span id="historyCount" class="badge bg-secondary">{{ count($history) }}</span>
                </div>
                <div id="historyList">
                    @forelse($history as $item)
                        <div class="history-item" data-id="{{ $item['id'] }}">
                            <div class="fw-bold text-truncate mb-1">{{ Str::limit($item['question'], 40) }}</div>
                            <div class="small text-muted">{{ \Carbon\Carbon::parse($item['timestamp'])->diffForHumans() }}
                            </div>
                        </div>
                    @empty
                        <div class="text-muted text-center">
                            <i class="fas fa-history"></i><br>No history yet
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="conversation">
                <form id="aiForm" class="mb-4">@csrf
                    <div class="input-group">
                        <input id="questionInput" name="question" type="text" class="form-control"
                            placeholder="Ask me anything..." required />
                        <button id="askBtn" type="submit" class="btn btn-primary">
                            <span id="askBtnText">Send</span>
                            <span id="askBtnSpinner" class="spinner-border spinner-border-sm d-none ms-2"></span>
                        </button>
                    </div>
                </form>

                <div id="formAlert"></div>

                <div id="conversationView" class="d-flex flex-column">
                    <div class="empty-state">
                        <i class="fas fa-robot"></i>
                        <h4>Welcome to Milind AI!</h4>
                        <p class="mb-0">Ask me anything to get started. I'm here to help!</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <!-- Prism core + a set of language components (add others as needed) -->

    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-markup.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-markup-templating.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-php.min.js"></script>
    <script>
        (function() {
            // DOM refs
            const aiForm = document.getElementById('aiForm');
            const questionInput = document.getElementById('questionInput');
            const askBtn = document.getElementById('askBtn');
            const askBtnText = document.getElementById('askBtnText');
            const askBtnSpinner = document.getElementById('askBtnSpinner');
            const conversationView = document.getElementById('conversationView');
            const historyList = document.getElementById('historyList');
            const historyCount = document.getElementById('historyCount');
            const clearHistoryBtn = document.getElementById('clearHistory');
            const formAlert = document.getElementById('formAlert');
            const tokenMeta = document.querySelector('meta[name="csrf-token"]');
            const token = tokenMeta ? tokenMeta.content : '';

            let currentHistoryId = null;
            // --- Safe initialization of conversationHistory ---
            let conversationHistory = @json($history ?? []);

            // Ensure conversationHistory is a true array (coerce if server returned an object or null)
            if (!Array.isArray(conversationHistory)) {
                console.warn('conversationHistory unexpectedly not an Array — coercing to Array. value:',
                    conversationHistory);
                if (conversationHistory && typeof conversationHistory === 'object') {
                    // Convert object keyed by id into an array of values (useful if Laravel produced an associative object)
                    conversationHistory = Object.values(conversationHistory);
                } else {
                    conversationHistory = [];
                }
            }

            const LOCAL_KEY = 'milind_ai_history_v1';
            loadLocalHistory();

            function setProcessing(state) {
                if (state) {
                    askBtn.setAttribute('disabled', 'disabled');
                    askBtnText.textContent = 'Processing';
                    askBtnSpinner.classList.remove('d-none');
                    questionInput.setAttribute('disabled', 'disabled');
                } else {
                    askBtn.removeAttribute('disabled');
                    askBtnText.textContent = 'Send';
                    askBtnSpinner.classList.add('d-none');
                    questionInput.removeAttribute('disabled');
                }
            }

            function showAlert(message, type = 'danger') {
                formAlert.innerHTML =
                    `<div class="alert alert-${type} alert-dismissible fade show" role="alert">${message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
                setTimeout(() => formAlert.innerHTML = '', 5000);
            }

            function updateHistoryCount() {
                const count = historyList.querySelectorAll('.history-item').length;
                historyCount.textContent = count;
            }

            function escapeHtml(s) {
                const d = document.createElement('div');
                d.textContent = String(s ?? '');
                return d.innerHTML;
            }
            window.escapeHtml = escapeHtml;

            function loadLocalHistory() {
                try {
                    const raw = localStorage.getItem(LOCAL_KEY);
                    if (!raw) return;
                    const local = JSON.parse(raw);
                    if (!Array.isArray(local) || local.length === 0) return;

                    // Merge: keep server items first, then local ones that don't exist
                    // Guard conversationHistory in case it's not an array (should be fixed above)
                    const ids = new Set((conversationHistory || []).map(h => h.id));
                    for (const item of local) {
                        if (!ids.has(item.id)) {
                            conversationHistory.push(item);
                        }
                    }

                    // If server provided nothing and we have local, use local
                    if ((conversationHistory || []).length === 0 && Array.isArray(local)) {
                        conversationHistory = local;
                    }

                    renderHistoryList();
                } catch (e) {
                    console.warn('loadLocalHistory error', e);
                }
            }


            function saveLocalHistory() {
                try {
                    localStorage.setItem(LOCAL_KEY, JSON.stringify((conversationHistory || []).slice(0, 200)));
                } catch (e) {
                    console.warn('saveLocalHistory error', e);
                }
            }

            function renderHistoryList() {
                historyList.innerHTML = '';
                if (!conversationHistory || conversationHistory.length === 0) {
                    historyList.innerHTML =
                        `<div class="text-muted text-center"><i class="fas fa-history"></i><br>No history yet</div>`;
                    updateHistoryCount();
                    return;
                }
                const list = [...conversationHistory].sort((a, b) => new Date(b.timestamp) - new Date(a.timestamp));
                for (const item of list) {
                    const div = document.createElement('div');
                    div.className = 'history-item';
                    div.setAttribute('data-id', item.id);
                    div.innerHTML =
                        `<div class="fw-bold text-truncate mb-1">${escapeHtml((item.question||'').substring(0,40))}${(item.question||'').length>40 ? '...' : ''}</div><div class="small text-muted">${new Date(item.timestamp).toLocaleString()}</div>`;
                    div.addEventListener('click', () => loadHistoryItem(item.id));
                    historyList.appendChild(div);
                }
                updateHistoryCount();
            }

            function loadHistoryItem(historyId) {
                const item = conversationHistory.find(h => h.id === historyId);
                if (!item) return;
                currentHistoryId = historyId;
                document.querySelectorAll('.history-item').forEach(el => el.classList.remove('active'));
                document.querySelector(`[data-id="${historyId}"]`)?.classList.add('active');
                displayHistoryConversation(item);
            }

            function displayHistoryConversation(item) {
                conversationView.innerHTML = '';
                const card = document.createElement('div');
                card.className = 'ai-card';
                card.innerHTML = `
<div class="card-body">
  <div class="row g-0">
    <div class="col-5 user-section">
      <div class="fw-bold text-primary mb-2"><i class="fas fa-user"></i> You</div>
      <p class="mb-0">${escapeHtml(item.question || '')}</p>
    </div>
    <div class="col-7 ai-section">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="fw-bold text-success"><i class="fas fa-robot"></i> Milind AI</div>
        <button class="btn btn-sm copy-btn"><i class="fas fa-copy"></i> Copy</button>
      </div>
      <div class="answer">${parseAndFormatContent(item.answer || 'No answer available')}
        ${item.explanation ? `<hr class="my-2"><small class="text-muted"><strong>Explanation:</strong> ${parseAndFormatContent(item.explanation)}</small>` : ''}
      </div>
    </div>
  </div>
  <div class="text-muted small mt-2"><i class="fas fa-clock"></i> ${new Date(item.timestamp).toLocaleString()}</div>
</div>
`;
                conversationView.appendChild(card);

                const answerEl = card.querySelector('.answer');
                const copyBtn = card.querySelector('.copy-btn');
                copyBtn.addEventListener('click', () => {
                    navigator.clipboard.writeText(answerEl.textContent.trim()).then(() => {
                        copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied!';
                        setTimeout(() => copyBtn.innerHTML = '<i class="fas fa-copy"></i> Copy', 1500);
                    });
                });

                processCodeBlocks(answerEl);
                // Prism highlighting - safe
                try {
                    Prism.highlightAllUnder(answerEl);
                } catch (err) {
                    console.warn('Prism highlightAllUnder failed', err);
                }
            }

            function addToHistory(chat) {
                const historyItem = document.createElement('div');
                historyItem.className = 'history-item';
                historyItem.setAttribute('data-id', chat.id);
                historyItem.innerHTML =
                    `<div class="fw-bold text-truncate mb-1">${escapeHtml((chat.question||'').substring(0,40))}${(chat.question||'').length>40 ? '...' : ''}</div><div class="small text-muted">Just now</div>`;
                historyItem.addEventListener('click', () => loadHistoryItem(chat.id));

                const first = historyList.querySelector('.history-item');
                if (first) historyList.insertBefore(historyItem, first);
                else {
                    const empty = historyList.querySelector('.text-muted.text-center');
                    if (empty) empty.remove();
                    historyList.appendChild(historyItem);
                }

                conversationHistory.unshift(chat);
                conversationHistory = conversationHistory.slice(0, 200);
                updateHistoryCount();
                saveLocalHistory();
            }

            function createNewConversationCard(question) {
                conversationView.innerHTML = '';
                currentHistoryId = null;
                document.querySelectorAll('.history-item').forEach(el => el.classList.remove('active'));
                const card = document.createElement('div');
                card.className = 'ai-card';
                card.innerHTML = `
<div class="card-body">
  <div class="row g-0">
    <div class="col-5 user-section">
      <div class="fw-bold text-primary mb-2"><i class="fas fa-user"></i> You</div>
      <p class="mb-0">${escapeHtml(question)}</p>
    </div>
    <div class="col-7 ai-section">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="fw-bold text-success"><i class="fas fa-robot"></i> Milind AI</div>
        <button class="btn btn-sm copy-btn" disabled><i class="fas fa-copy"></i> Copy</button>
      </div>
      <div class="answer"><div class="typing-indicator"><span>Thinking</span>
        <div class="typing-dots"><span></span><span></span><span></span></div></div></div>
    </div>
  </div>
</div>`;
                conversationView.appendChild(card);
                return card;
            }

            // streaming submit (keeps your existing streaming approach)
            aiForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const question = questionInput.value.trim();
                if (!question) return;
                setProcessing(true);
                formAlert.innerHTML = '';

                const card = createNewConversationCard(question);
                const answerEl = card.querySelector('.answer');
                const copyBtn = card.querySelector('.copy-btn');

                try {
                    const response = await fetch("{{ route('ai.stream.ask') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'Accept': 'text/plain'
                        },
                        body: JSON.stringify({
                            question
                        })
                    });

                    if (!response.ok) throw new Error(`HTTP ${response.status}: ${response.statusText}`);

                    const reader = response.body.getReader();
                    const decoder = new TextDecoder();
                    let buffer = '';
                    let finalAnswer = '';
                    let finalExplanation = '';

                    while (true) {
                        const {
                            value,
                            done
                        } = await reader.read();
                        if (done) break;
                        buffer += decoder.decode(value, {
                            stream: true
                        });

                        // process full lines (ndjson)
                        const lines = buffer.split('\n');
                        buffer = lines.pop() || '';
                        for (const line of lines) {
                            if (!line.trim()) continue;
                            try {
                                const data = JSON.parse(line);
                                if (data.message && data.message.content) finalAnswer += data.message
                                    .content;
                                else if (data.answer) finalAnswer += data.answer;
                                if (data.explanation) finalExplanation += data.explanation;

                                let displayContent = '';
                                if (finalAnswer) displayContent += parseAndFormatContent(finalAnswer);
                                if (finalExplanation) displayContent +=
                                    `<hr class="my-2"><small class="text-muted"><strong>Explanation:</strong> ${parseAndFormatContent(finalExplanation)}</small>`;
                                answerEl.innerHTML = displayContent ||
                                    `<div class="typing-indicator">...thinking...</div>`;

                                // process any code blocks and highlight safely
                                processCodeBlocks(answerEl);

                            } catch (parseErr) {
                                console.log('JSON parse error:', parseErr, 'line:', line);
                            }
                        }
                    }

                    // process leftover buffer
                    if (buffer.trim()) {
                        try {
                            const data = JSON.parse(buffer.trim());
                            if (data.message && data.message.content) finalAnswer += data.message.content;
                            else if (data.answer) finalAnswer += data.answer;
                            if (data.explanation) finalExplanation += data.explanation;
                        } catch (err) {
                            // maybe raw final text => append raw buffer
                            finalAnswer += buffer;
                        }
                    }

                    if (!finalAnswer && !finalExplanation) finalAnswer =
                        "I apologize, but I couldn't generate a response. Please try again.";

                    let finalContent = '';
                    if (finalAnswer) finalContent += parseAndFormatContent(finalAnswer);
                    if (finalExplanation) finalContent +=
                        `<hr class="my-2"><small class="text-muted"><strong>Explanation:</strong> ${parseAndFormatContent(finalExplanation)}</small>`;

                    answerEl.innerHTML = finalContent;
                    processCodeBlocks(answerEl);

                    // enable copy
                    copyBtn.removeAttribute('disabled');
                    copyBtn.addEventListener('click', () => {
                        navigator.clipboard.writeText(answerEl.textContent.trim()).then(() => {
                            copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied!';
                            setTimeout(() => copyBtn.innerHTML =
                                '<i class="fas fa-copy"></i> Copy', 1400);
                        });
                    });

                    // save to history
                    const chat = {
                        id: 'chat_' + Date.now(),
                        question,
                        answer: finalAnswer,
                        explanation: finalExplanation,
                        timestamp: new Date().toISOString()
                    };
                    addToHistory(chat);

                } catch (err) {
                    console.error('Streaming error:', err);
                    answerEl.innerHTML =
                        `<div class="text-danger"><i class="fas fa-exclamation-triangle"></i> Error: ${escapeHtml(err.message || String(err))}</div>`;
                    showAlert('Failed to get response from AI. Please try again.');
                } finally {
                    setProcessing(false);
                    questionInput.value = '';
                    questionInput.focus();
                }
            });

            // click handler for history items (delegated)
            document.addEventListener('click', (e) => {
                const hi = e.target.closest('.history-item');
                if (hi) {
                    const id = hi.getAttribute('data-id');
                    loadHistoryItem(id);
                }
            });

            // clear history (server call)
            clearHistoryBtn.addEventListener('click', async () => {
                if (!confirm('Are you sure you want to clear all chat history?')) return;
                try {
                    const res = await fetch("{{ url('/ai/clear-history') }}", {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': token,
                            'Content-Type': 'application/json'
                        }
                    });
                    if (res.ok) {
                        historyList.innerHTML =
                            `<div class="text-muted text-center"><i class="fas fa-history"></i><br>No history yet</div>`;
                        conversationView.innerHTML =
                            `<div class="empty-state"><i class="fas fa-robot"></i><h4>Welcome to Milind AI!</h4><p class="mb-0">Ask me anything to get started. I'm here to help!</p></div>`;
                        conversationHistory = [];
                        saveLocalHistory();
                        updateHistoryCount();
                        showAlert('History cleared successfully!', 'success');
                    } else throw new Error('Failed to clear history');
                } catch (e) {
                    showAlert('Failed to clear history. Please try again.');
                }
            });

            // keyboard UX
            questionInput.focus();
            questionInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    aiForm.dispatchEvent(new Event('submit'));
                }
            });

            /**********************
             * parseAndFormatContent
             * - extracts fenced code blocks (```lang ... ```)
             * - returns HTML string where code blocks are rendered in .ai-code-card
             * - plain text is escaped, inline `code` replaced, urls linkified, paragraphs preserved
             **********************/
            function parseAndFormatContent(raw) {
                if (raw === null || raw === undefined) return '';

                const escapeHtmlLocal = (s) => {
                    const d = document.createElement('div');
                    d.textContent = String(s ?? '');
                    return d.innerHTML;
                };

                const text = String(raw);

                // regex: capture optional language and code inside fences. handles missing closing fence.
                const fenceRe = /```([\w+\-]*)\r?\n?([\s\S]*?)(?:```|$)/g;
                let lastIndex = 0;
                let out = '';
                let m;

                // convert plain-text segment into safe HTML with inline code, links, paragraphs
                const textToHtml = (segment) => {
                    if (!segment) return '';
                    let t = escapeHtmlLocal(segment);

                    // inline code
                    t = t.replace(/`([^`\n]+)`/g, (_, c) => `<code>${escapeHtmlLocal(c)}</code>`);

                // linkify
                t = t.replace(/(https?:\/\/[^\s<]+)/g, (u) => {
                    const safe = escapeHtmlLocal(u);
                    return `<a href="${safe}" target="_blank" rel="noopener noreferrer">${safe}</a>`;
                });

                // paragraphs: split by two or more newlines
                const parts = t.split(/\n\s*\n/).map(p => {
                    const trimmed = p.trim();
                    if (!trimmed) return '';
                    return '<p>' + trimmed.replace(/\n/g, '<br>') + '</p>';
                }).filter(Boolean);

                return parts.join('\n\n');
            };

            while ((m = fenceRe.exec(text)) !== null) {
                const idx = m.index;
                // push text before fence
                const before = text.slice(lastIndex, idx);
                out += textToHtml(before);

                const langRaw = (m[1] || '').trim();
                const codeRaw = m[2] ?? '';

                const language = langRaw ? langRaw.toLowerCase() : 'text';
                const safeLang = escapeHtmlLocal(language);
                // choose fallback to "markup" if html-like or "text" otherwise
                const prismClass = language ? `language-${safeLang}` : 'language-text';
                const codeEscaped = escapeHtmlLocal(codeRaw.trim());

                // build code card
                out += `<div class="ai-code-card">
                  <div class="code-header">
                    <div class="code-lang">${safeLang}</div>
                    <div class="code-actions"><button class="btn btn-sm btn-outline-light code-inline-copy" data-lang="${safeLang}"><i class="fas fa-copy"></i> Copy</button></div>
                  </div>
                  <pre><code class="${prismClass}">${codeEscaped}</code></pre>
                </div>`;
                    lastIndex = fenceRe.lastIndex;
                }

                // remainder
                const remainder = text.slice(lastIndex);
                out += textToHtml(remainder || '');

                return out;
            }

            /*****************************************
             * processCodeBlocks(container)
             * - attaches copy button handlers for .ai-code-card
             * - attaches fallback floating copy for bare <pre>
             * - highlights code via Prism with try/catch
             *****************************************/
            function processCodeBlocks(container) {
                if (!container) return;

                // attach card-level copy buttons (one per card)
                const cardButtons = container.querySelectorAll('.ai-code-card .code-inline-copy');
                cardButtons.forEach(btn => {
                    if (btn.__attached) return;
                    btn.__attached = true;
                    btn.addEventListener('click', (ev) => {
                        const card = ev.currentTarget.closest('.ai-code-card');
                        if (!card) return;
                        const codeEl = card.querySelector('pre code');
                        if (!codeEl) return;
                        navigator.clipboard.writeText(codeEl.textContent).then(() => {
                            const old = btn.innerHTML;
                            btn.innerHTML = '<i class="fas fa-check"></i> Copied';
                            setTimeout(() => btn.innerHTML = old, 1400);
                        }).catch(() => {
                            btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';
                            setTimeout(() => btn.innerHTML = '<i class="fas fa-copy"></i> Copy',
                                1400);
                        });
                    });
                });

                // fallback copy for plain pre tags (not inside ai-code-card)
                const pres = container.querySelectorAll('pre');
                pres.forEach(pre => {
                    if (pre.__copyAttached) return;
                    pre.__copyAttached = true;

                    // highlight if inside card already handled below
                    const codeEl = pre.querySelector('code');
                    // If this pre is inside ai-code-card, we already have header copy so just highlight
                    if (pre.closest('.ai-code-card')) {
                        if (codeEl) {
                            try {
                                Prism.highlightElement(codeEl);
                            } catch (err) {
                                console.warn('Prism highlight failed', err);
                            }
                        }
                        return;
                    }

                    // add floating copy button
                    const btn = document.createElement('button');
                    btn.className = 'btn btn-sm btn-outline-light code-copy-btn';
                    btn.style.position = 'absolute';
                    btn.style.top = '6px';
                    btn.style.right = '6px';
                    btn.style.zIndex = '20';
                    btn.style.padding = '4px 8px';
                    btn.innerHTML = '<i class="fas fa-copy"></i>';
                    // ensure container positioning
                    if (getComputedStyle(pre).position === 'static') pre.style.position = 'relative';
                    pre.appendChild(btn);

                    btn.addEventListener('click', () => {
                        const codeEl = pre.querySelector('code');
                        if (!codeEl) return;
                        navigator.clipboard.writeText(codeEl.textContent).then(() => {
                            const old = btn.innerHTML;
                            btn.innerHTML = '<i class="fas fa-check"></i>';
                            setTimeout(() => btn.innerHTML = old, 1400);
                        }).catch(() => {
                            btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';
                            setTimeout(() => btn.innerHTML = '<i class="fas fa-copy"></i>',
                                1400);
                        });
                    });

                    // highlight code
                    if (codeEl) {
                        try {
                            Prism.highlightElement(codeEl);
                        } catch (err) {
                            console.warn('Prism highlight failed', err);
                        }
                    }
                });

                // Finally highlight all <pre><code> under container (defensive)
                try {
                    const codes = container.querySelectorAll('pre code');
                    codes.forEach(c => {
                        try {
                            Prism.highlightElement(c);
                        } catch (err) {
                            /* swallow */
                        }
                    });
                } catch (e) {
                    /* swallow */
                }
            }

        })(); // end IIFE
    </script>
@endsection
