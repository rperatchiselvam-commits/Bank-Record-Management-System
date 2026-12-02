let accounts = [];
let activeAccountSession = null;

// Tab switcher supporting 4 modules
function switchTab(tab) {
    const tabs = {
        'create': { btn: 'tab-create', panel: 'panel-create', style: 'bg-indigo-600 text-white shadow-md' },
        'secure-auth': { btn: 'tab-secure-auth', panel: 'panel-secure-auth', style: 'bg-emerald-600 text-white shadow-md' },
        'transfer': { btn: 'tab-transfer', panel: 'panel-transfer', style: 'bg-cyan-600 text-white shadow-md' },
        'loan': { btn: 'tab-loan', panel: 'panel-loan', style: 'bg-purple-600 text-white shadow-md' }
    };

    Object.keys(tabs).forEach(k => {
        const isTarget = k === tab;
        document.getElementById(tabs[k].panel).classList.toggle('hidden', !isTarget);
        document.getElementById(tabs[k].btn).className = isTarget 
            ? `py-2.5 px-2 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1 ${tabs[k].style}`
            : `py-2.5 px-2 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1 text-slate-400 hover:text-slate-200 hover:bg-slate-900`;
    });
}

function showNotification(msg, status = 'success') {
    const el = document.getElementById('toast');
    el.className = `p-4 rounded-xl text-sm font-medium flex items-center gap-3 transition-all border shadow-lg ${
        status === 'success' ? 'bg-emerald-950/80 border-emerald-800 text-emerald-300' : 'bg-rose-950/80 border-rose-800 text-rose-300'
    }`;
    el.innerHTML = `<i data-lucide="${status === 'success' ? 'check-circle-2' : 'alert-octagon'}" class="w-5 h-5 flex-shrink-0"></i> <span>${msg}</span>`;
    el.classList.remove('hidden');
    lucide.createIcons();
    setTimeout(() => el.classList.add('hidden'), 5000);
}

async function fetchDatabase() {
    try {
        const res = await fetch('api.php?action=list');
        accounts = await res.json();
        renderAccountsIndex();
    } catch (err) {
        showNotification("Failed to connect database.", "error");
    }
}

async function handleCreateAccount(e) {
    e.preventDefault();
    const bank = document.getElementById('regBank').value;
    const name = document.getElementById('regName').value.trim();
    const password = document.getElementById('regPassword').value;
    const deposit = parseFloat(document.getElementById('regDeposit').value);

    if (!/^[a-zA-Z\s]+$/.test(name)) {
        showNotification("Account name must contain letters only.", "error");
        return;
    }
    if (!/^\d{4}$/.test(password)) {
        showNotification("Password must be exactly 4 numbers.", "error");
        return;
    }

    try {
        const res = await fetch('api.php?action=create', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ bank, name, password, deposit })
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message);
            document.getElementById('createForm').reset();
            fetchDatabase();
        } else {
            showNotification(data.message, "error");
        }
    } catch (err) {
        showNotification("Error linking connection.", "error");
    }
}

async function authenticateSession() {
    const name = document.getElementById('authName').value.trim();
    const password = document.getElementById('authPassword').value;

    try {
        const res = await fetch('api.php?action=login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name, password })
        });
        const data = await res.json();

        if (data.status === 'success') {
            activeAccountSession = data.account;
            showNotification("Account Found!");
            revealSessionDashboard();
        } else {
            showNotification(data.message, "error");
        }
    } catch (err) {
        showNotification("Authentication failure.", "error");
    }
}

function revealSessionDashboard() {
    document.getElementById('authGate').classList.add('hidden');
    document.getElementById('activeSessionWorkspace').classList.remove('hidden');

    document.getElementById('activeBankTitle').textContent = activeAccountSession.bank;
    document.getElementById('activeHolderName').textContent = activeAccountSession.name;
    document.getElementById('activeBalanceDisplay').textContent = `$${activeAccountSession.deposit.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
    
    renderSessionAuditLogs();
}

async function executeActiveTransaction(e) {
    e.preventDefault();
    const type = document.getElementById('txAction').value;
    const amount = parseFloat(document.getElementById('txAmount').value);

    try {
        const res = await fetch('api.php?action=transaction', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ account_id: activeAccountSession.id, type, amount })
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message);
            
            const reAuthRes = await fetch('api.php?action=login', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name: activeAccountSession.name, password: document.getElementById('authPassword').value })
            });
            const reAuthData = await reAuthRes.json();
            activeAccountSession = reAuthData.account;
            
            revealSessionDashboard();
            fetchDatabase();
            document.getElementById('txAmount').value = '';
        } else {
            showNotification(data.message, "error");
        }
    } catch (err) {
        showNotification("Transaction pipeline error.", "error");
    }
}

async function handleFundTransfer(e) {
    e.preventDefault();
    const sender = document.getElementById('transferSender').value.trim();
    const pin = document.getElementById('transferPin').value;
    const receiver = document.getElementById('transferReceiver').value.trim();
    const amount = parseFloat(document.getElementById('transferAmount').value);

    if (sender.toLowerCase() === receiver.toLowerCase()) {
        showNotification("Sender and receiver cannot be the same account.", "error");
        return;
    }

    try {
        const res = await fetch('api.php?action=transfer', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sender, pin, receiver, amount })
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message);
            document.getElementById('transferSender').value = '';
            document.getElementById('transferPin').value = '';
            document.getElementById('transferReceiver').value = '';
            document.getElementById('transferAmount').value = '';
            fetchDatabase();
        } else {
            showNotification(data.message, "error");
        }
    } catch (err) {
        showNotification("Transfer request failed.", "error");
    }
}

// Handler for Module 4: Loan Application
async function handleLoanApplication(e) {
    e.preventDefault();
    const name = document.getElementById('loanName').value.trim();
    const pin = document.getElementById('loanPin').value;
    const loanType = document.getElementById('loanType').value;
    const amount = parseFloat(document.getElementById('loanAmount').value);

    try {
        const res = await fetch('api.php?action=loan', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name, pin, loanType, amount })
        });
        const data = await res.json();

        if (data.status === 'success') {
            showNotification(data.message);
            document.getElementById('loanName').value = '';
            document.getElementById('loanPin').value = '';
            document.getElementById('loanAmount').value = '';
            fetchDatabase();
        } else {
            showNotification(data.message, "error");
        }
    } catch (err) {
        showNotification("Loan processing failed.", "error");
    }
}

function renderSessionAuditLogs() {
    const list = document.getElementById('auditLogList');
    if (!activeAccountSession.ledger || activeAccountSession.ledger.length === 0) {
        list.innerHTML = `<div class="p-3 text-slate-600">No logs available.</div>`;
        return;
    }
    list.innerHTML = activeAccountSession.ledger.map(item => `
        <div class="p-2.5 flex justify-between items-center bg-slate-900 border-b border-slate-950 text-[11px]">
            <div class="text-left">
                <span class="block font-semibold text-slate-300">${item.type}</span>
                <span class="text-[10px] text-slate-500">${item.date}</span>
            </div>
            <span class="font-mono font-bold ${item.type.includes('Debited') || item.type.includes('Sent') ? 'text-rose-400' : 'text-emerald-400'}">
                ${item.type.includes('Debited') || item.type.includes('Sent') ? '-' : '+'}$${parseFloat(item.amount).toFixed(2)}
            </span>
        </div>
    `).join('');
}

function destroySession() {
    activeAccountSession = null;
    document.getElementById('authName').value = '';
    document.getElementById('authPassword').value = '';
    document.getElementById('authGate').classList.remove('hidden');
    document.getElementById('activeSessionWorkspace').classList.add('hidden');
    showNotification("Session exited safely.");
}

function renderAccountsIndex() {
    const container = document.getElementById('ledgerIndexList');
    const search = document.getElementById('searchBar').value.toLowerCase();
    
    document.getElementById('accountCount').textContent = `${accounts.length} Account${accounts.length !== 1 ? 's' : ''}`;

    const assetAggregate = accounts.reduce((sum, acc) => sum + parseFloat(acc.deposit), 0);
    document.getElementById('vaultMetrics').classList.toggle('hidden', accounts.length === 0);
    document.getElementById('totalCapital').textContent = `$${assetAggregate.toLocaleString('en-US', {minimumFractionDigits:2})}`;
    
    const subset = accounts.filter(acc => acc.name.toLowerCase().includes(search));

    if (subset.length === 0) {
        container.className = "flex-1 overflow-y-auto space-y-3 pr-1 text-slate-600 text-xs flex flex-col justify-center items-center text-center";
        container.innerHTML = `<i data-lucide="search-code" class="w-8 h-8 mb-1 text-slate-700"></i> Account not found.`;
        lucide.createIcons();
        return;
    }

    container.className = "flex-1 overflow-y-auto space-y-2.5 pr-1";
    container.innerHTML = subset.map(acc => `
        <div class="bg-slate-900/60 border border-slate-800/80 p-3 rounded-xl flex justify-between items-center hover:border-slate-700 transition-colors">
            <div class="text-left">
                <span class="block font-bold text-slate-200 text-xs">${acc.name}</span>
                <span class="text-[10px] text-slate-400 flex items-center gap-1 mt-0.5 font-medium">
                    <i data-lucide="building-2" class="w-3 h-3 text-slate-500"></i> ${acc.bank}
                </span>
            </div>
            <div class="text-right">
                <span class="text-xs font-mono font-bold text-slate-500 block">$••••••</span>
            </div>
        </div>
    `).join('');

    lucide.createIcons();
}

window.onload = () => {
    lucide.createIcons();
    fetchDatabase();
};