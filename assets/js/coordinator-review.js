(async function () {
  const list = document.getElementById('management-list');
  const message = document.getElementById('management-message');
  async function request(action, data) {
    const response = await fetch('../api/coordinator-registration.php?action=' + action, {
      method: data ? 'POST' : 'GET', cache: 'no-store', headers: { 'Content-Type': 'application/json' },
      body: data ? JSON.stringify(data) : undefined
    });
    const result = await response.json();
    if (!response.ok) throw Error(result.error || 'Review could not be loaded.');
    return result;
  }
  async function load() {
    list.replaceChildren();
    try {
      const result = await request('list');
      if (!result.requests.length) message.textContent = 'No coordinator registrations.';
      for (const row of result.requests) {
        const card = document.createElement('article'); card.className = 'panel management-card';
        const heading = document.createElement('h2'); heading.textContent = row.name;
        const detail = document.createElement('p');
        detail.textContent = [row.email, 'Staff ID ' + row.staff_id, row.campus, row.faculty, row.status, row.review_reason].filter(Boolean).join(' · ');
        card.append(heading, detail);
        if (row.status === 'pending') {
          const codes = typeof row.programme_codes === 'string' ? JSON.parse(row.programme_codes) : row.programme_codes;
          const label = document.createElement('label'); label.textContent = 'Approved programmes (optional)';
          const select = document.createElement('select'); select.multiple = true; select.size = 5;
          for (const programme of result.options.programmes.filter(p => p.campus === row.campus && p.faculty === row.faculty)) {
            select.add(new Option(programme.code + ' — ' + programme.name, programme.code, false, codes.includes(programme.code)));
          }
          label.append(select);
          const confirmation = document.createElement('label');
          const verified = document.createElement('input'); verified.type = 'checkbox';
          confirmation.append(verified, document.createTextNode(' I verified this staff ID against an authorized UiTM staff record.'));
          const reasonLabel = document.createElement('label'); reasonLabel.textContent = 'Review reason (required for rejection)';
          const reason = document.createElement('textarea'); reason.maxLength = 2000; reasonLabel.append(reason);
          card.append(label, confirmation, reasonLabel);
          for (const decision of ['approve', 'reject']) {
            const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-outline';
            button.textContent = decision === 'approve' ? 'Approve coordinator' : 'Reject';
            button.addEventListener('click', async () => {
              if (decision === 'approve' && !verified.checked) { message.textContent = 'Verify the staff ID first.'; return; }
              if (decision === 'reject' && !reason.value.trim()) { message.textContent = 'Enter a rejection reason.'; return; }
              card.querySelectorAll('button').forEach(b => b.disabled = true);
              try {
                await request('review', { id: row.id, decision, reason: reason.value, staff_id_verified: verified.checked, programme_codes: Array.from(select.selectedOptions, option => option.value) });
                message.textContent = 'Review saved.'; await load();
              } catch (error) { message.textContent = error.message; card.querySelectorAll('button').forEach(b => b.disabled = false); }
            });
            card.append(button);
          }
        }
        list.append(card);
      }
    } catch (error) { message.textContent = error.message; }
  }
  await load();
})();
