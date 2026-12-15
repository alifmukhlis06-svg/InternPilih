(function () {
  const api = window.appUrl('/api/academic-supervisors.php');
  const byId = id => document.getElementById(id);
  const message = byId('supervisor-message');
  let supervisors = [], students = [], editingId = null;
  const selected = new Set();
  let pending = false;
  function visibleStudents() {
    const search=byId('student-search').value.trim().toLowerCase(), filter=byId('student-filter').value;
    return students.filter(s => (filter==='all' || (filter==='assigned' ? Boolean(s.academic_supervisor_id) : !s.academic_supervisor_id)) && [s.name,s.matric_id].some(v=>String(v||'').toLowerCase().includes(search)));
  }
  function updateSelection() {
    byId('selection-count').textContent=selected.size+' selected';
    byId('assign-selected').disabled=pending || !selected.size || !supervisors.length;
    byId('remove-selected').disabled=pending || !selected.size;
    const visible=visibleStudents(), count=visible.filter(s=>selected.has(String(s.user_id))).length;
    byId('select-all-students').checked=visible.length>0 && count===visible.length;
    byId('select-all-students').indeterminate=count>0 && count<visible.length;
  }
  function openSupervisor(supervisor=null) {
    editingId=supervisor ? Number(supervisor.id) : null;
    const form=byId('supervisor-form'); form.reset();
    if(supervisor) {
      for(const field of ['name','staff_id','email','phone']) form.elements[field].value=supervisor[field] || '';
      form.elements.email_approved_for_contact.checked=[true,'t',1,'1'].includes(supervisor.email_approved_for_contact);
    }
    byId('form-title').textContent=supervisor ? 'Edit Academic Supervisor' : 'Add Academic Supervisor';
    byId('supervisor-form-message').textContent='';
    byId('supervisor-dialog').showModal();
  }
  async function request(action, body) {
    const response = await fetch(api + '?action=' + action, {method: body ? 'POST' : 'GET', headers: body ? {'Content-Type':'application/json'} : {}, credentials:'same-origin', cache:'no-store', body: body ? JSON.stringify(body) : undefined});
    const data = await response.json();
    if (!response.ok) throw Error(data.error || 'Request failed.');
    return data;
  }
  function node(tag, text, className) {
    const element = document.createElement(tag);
    element.textContent = text;
    if (className) element.className = className;
    return element;
  }
  function optionLabel(supervisor) { return `${supervisor.name} · ${supervisor.staff_id} (#${supervisor.id})`; }
  function render() {
    const query = byId('supervisor-search').value.trim().toLowerCase();
    const directory = byId('supervisor-directory');
    directory.replaceChildren();
    for (const supervisor of supervisors.filter(item => [item.name,item.staff_id,item.email].some(value => String(value).toLowerCase().includes(query)))) {
      const card = node('article','', 'supervisor-item');
      card.append(node('h4', supervisor.name),node('p',`${supervisor.staff_id} · ${supervisor.email}`),node('p',`${supervisor.student_count} assigned student(s) · ${supervisor.phone || 'No phone'}`));
      const edit = node('button','Edit','btn btn-outline btn-sm'); edit.type='button';
      edit.addEventListener('click', () => openSupervisor(supervisor)); card.append(edit); directory.append(card);
    }
    if (!directory.children.length) directory.append(node('p','No supervisors found.','supervisor-stat'));
    const options=byId('assign-supervisor'), previous=options.value;
    options.replaceChildren(new Option('Select supervisor',''));
    for(const supervisor of supervisors) options.append(new Option(optionLabel(supervisor),String(supervisor.id)));
    options.value=previous;
    byId('no-supervisors').hidden=supervisors.length>0;
    byId('supervisor-counts').textContent=students.length+' student(s) · '+students.filter(s=>!s.academic_supervisor_id).length+' unassigned';
    const list=byId('student-list'); list.replaceChildren();
    for(const student of visibleStudents()) {
      const row=document.createElement('tr'), cell=document.createElement('td'), checkbox=document.createElement('input');
      checkbox.type='checkbox';checkbox.value=String(student.user_id);checkbox.checked=selected.has(checkbox.value);
      checkbox.setAttribute('aria-label','Select '+student.name);
      checkbox.addEventListener('change',()=>{checkbox.checked ? selected.add(checkbox.value) : selected.delete(checkbox.value);updateSelection();});
      cell.append(checkbox);row.append(cell,node('td',student.name),node('td',student.matric_id || '—'),node('td',student.supervisor_name || 'Unassigned'));
      const status=node('td','');status.append(node('span',student.academic_supervisor_id ? 'Assigned' : 'Unassigned','badge '+(student.academic_supervisor_id ? 'badge-accepted' : 'badge-pending')));row.append(status);list.append(row);
    }
    if(!list.children.length){const row=document.createElement('tr'),cell=node('td','No students found.','supervisor-stat');cell.colSpan=5;row.append(cell);list.append(row);}
    updateSelection();
  }

  async function load() {
    const data=await request('list'); supervisors=data.supervisors; students=data.students;
    byId('supervisor-scope').textContent=`${data.scope.campus} → ${data.scope.faculty} → ${data.scope.programme}${data.scope.programme_codes?.length ? ' · '+data.scope.programme_codes.join(', ') : ''}`;
    render();
    const history=await request('history'); const target=byId('assignment-history'); target.replaceChildren();
    for (const row of history.history) target.append(node('div',`${row.student_name}: ${row.previous_name || 'Unassigned'} → ${row.new_name || 'Unassigned'} · ${new Date(row.changed_at).toLocaleString()}${row.internship_intake ? ' · '+row.internship_intake : ''}`,'supervisor-history'));
    if (!target.children.length) target.append(node('p','No assignment changes yet.','supervisor-stat'));
  }
  byId('supervisor-form').addEventListener('submit',async event=>{
    event.preventDefault(); if(pending)return; const form=event.currentTarget;
    const data={id:editingId,name:form.elements.name.value,staff_id:form.elements.staff_id.value,email:form.elements.email.value,phone:form.elements.phone.value,email_approved_for_contact:form.elements.email_approved_for_contact.checked};
    pending=true;const button=form.querySelector('[type=submit]');button.disabled=true;
    try {await request('save',data);byId('supervisor-dialog').close();message.textContent='Supervisor saved.';await load();}
    catch(error){byId('supervisor-form-message').textContent=error.message;}
    finally{pending=false;button.disabled=false;updateSelection();}
  });
  byId('cancel-edit').addEventListener('click',()=>byId('supervisor-dialog').close());
  async function assign(remove) {
    if(pending)return;
    const ids=[...selected].map(Number);if(!ids.length){message.textContent='Select at least one student.';return;}
    const supervisorId=remove ? null : Number(byId('assign-supervisor').value);
    if(!remove && !supervisors.some(s=>Number(s.id)===supervisorId)){byId('assignment-message').textContent='Choose a supervisor from the list.';return;}
    if(remove && !window.confirm('Remove assignment for '+ids.length+' student(s)?'))return;
    pending=true;updateSelection();const button=byId('assignment-form').querySelector('[type=submit]');button.disabled=true;
    try {
      const result=await request('assign',{student_ids:ids,supervisor_id:supervisorId,internship_intake:remove ? '' : byId('assign-intake').value});
      selected.clear();if(byId('assignment-dialog').open)byId('assignment-dialog').close();message.textContent=result.changed+' assignment(s) updated.';await load();
    } catch(error){(remove ? message : byId('assignment-message')).textContent=error.message;}
    finally{pending=false;button.disabled=false;updateSelection();}
  }
  byId('assign-selected').addEventListener('click',()=>{
    byId('assignment-form').reset();byId('assignment-message').textContent='';byId('assignment-selection').textContent=selected.size+' selected student(s)';byId('assignment-dialog').showModal();
  });
  byId('assignment-form').addEventListener('submit',event=>{event.preventDefault();assign(false);});
  byId('remove-selected').addEventListener('click',()=>assign(true));
  byId('select-visible').addEventListener('click',()=>{visibleStudents().forEach(s=>selected.add(String(s.user_id)));render();});
  byId('select-all-students').addEventListener('change',event=>{visibleStudents().forEach(s=>event.target.checked ? selected.add(String(s.user_id)) : selected.delete(String(s.user_id)));render();});
  document.querySelectorAll('[data-add-supervisor]').forEach(button=>button.addEventListener('click',()=>openSupervisor()));
  document.querySelectorAll('[data-close-dialog]').forEach(button=>button.addEventListener('click',()=>byId(button.dataset.closeDialog).close()));
  const tabs=[...document.querySelectorAll('[data-supervisor-tab]')];
  function activateTab(tab){
    tabs.forEach(button=>{const active=button===tab;button.classList.toggle('active',active);button.setAttribute('aria-selected',String(active));button.tabIndex=active ? 0 : -1;byId(button.getAttribute('aria-controls')).hidden=!active;});
  }
  tabs.forEach((tab,index)=>{
    tab.addEventListener('click',()=>activateTab(tab));
    tab.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight')next=(index+1)%tabs.length;else if(event.key==='ArrowLeft')next=(index+tabs.length-1)%tabs.length;else if(event.key==='Home')next=0;else if(event.key==='End')next=tabs.length-1;else return;event.preventDefault();activateTab(tabs[next]);tabs[next].focus();});
  });
  for (const id of ['supervisor-search','student-search']) byId(id).addEventListener('input',render);
  byId('student-filter').addEventListener('change',render);
  message.textContent='Loading...';
  Promise.resolve(window.authReady).then(load).then(()=>{message.textContent='';}).catch(error=>{message.textContent=error.message;});
})();
