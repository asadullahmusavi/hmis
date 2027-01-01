'use strict';

/** Progressive enhancement; the PHP transaction rechecks all conditions. */
(() => {
    // Establish enhanced controls before hci.js captures initial form state.
    // Progressive age/DOB selector. Inactive inputs are disabled so hidden
    // values cannot block native validation or overwrite the selected mode.
    document.querySelectorAll('[data-patient-birth]').forEach(group=>{
        const modes=[...group.querySelectorAll('input[name="_birth_mode"]')];
        const panels=[...group.querySelectorAll('[data-birth-panel]')];
        const sync=()=>{
            const mode=modes.find(input=>input.checked)?.value||'age';
            panels.forEach(panel=>{
                const active=panel.dataset.birthPanel===mode;
                panel.hidden=!active;
                panel.querySelectorAll('input,select').forEach(field=>{field.disabled=!active;});
            });
        };
        modes.forEach(input=>input.addEventListener('change',sync));
        group.closest('form')?.addEventListener('reset',()=>requestAnimationFrame(sync));
        window.addEventListener('pageshow',sync);
        sync();
    });
    const form=document.querySelector('[data-intake]');
    if(!form)return;
    const field=name=>form.elements.namedItem(name);
    const post=async(path,data,signal)=>{
        const body=new URLSearchParams({...data,_csrf:field('_csrf').value});
        const response=await fetch(path,{method:'POST',body,signal,headers:{Accept:'application/json'}});
        if(!response.ok||!response.headers.get('content-type')?.includes('application/json'))throw new Error('Lookup failed');
        return response.json();
    };
    const el=(tag,text,cls)=>{
        const node=document.createElement(tag);
        if(text!==undefined)node.textContent=text;
        if(cls)node.className=cls;
        return node;
    };
    if(form.dataset.intake==='patients'){
        const panel=form.querySelector('[data-duplicate-review]');
        const check=panel?.querySelector('[data-duplicate-check]');
        const token=field('_duplicate_token'),ack=field('_duplicate_ack');
        const status=panel?.querySelector('[data-duplicate-status]');
        const results=panel?.querySelector('[data-duplicate-candidates]');
        const more=panel?.querySelector('[data-duplicate-more]');
        const label=panel?.querySelector('[data-duplicate-ack]');
        const names=['name','father_name','sex','date_of_birth','birth_date_estimated','phone','province','_age_years','_age_months'];
        let request;
        const setAck=show=>{
            label.hidden=!show;ack.disabled=!show;ack.required=show;ack.checked=false;
        };
        const clear=()=>{
            request?.abort();request=null;
            delete check.dataset.hmisLoading;check.removeAttribute('aria-busy');
            token.value='';results.replaceChildren();more.hidden=true;
            setAck(false);status.textContent=panel.dataset.idle;
            check.disabled=!field('name').value.trim();
        };
        if(check){
            check.hidden=false;check.disabled=!field('name').value.trim();
            names.forEach(name=>{
                field(name)?.addEventListener('input',clear);
                field(name)?.addEventListener('change',clear);
            });
            form.querySelectorAll('input[name="_birth_mode"]').forEach(mode=>mode.addEventListener('change',clear));
            check.addEventListener('click',async()=>{
                clear();
                const controller=new AbortController();request=controller;
                check.disabled=true;check.dataset.hmisLoading='';check.setAttribute('aria-busy','true');status.textContent=panel.dataset.checking;
                try{
                    const data={_request_key:field('_request_key').value};
                    names.forEach(name=>data[name]=field(name)?.value||'');
                    if(field('_birth_mode'))data._birth_mode=field('_birth_mode').value;
                    const review=await post('/intake/duplicates',data,controller.signal);
                    if(request!==controller||controller.signal.aborted)return;
                    if(!Array.isArray(review.candidates)||typeof review.token!=='string')throw new Error('Invalid lookup');
                    token.value=review.token;
                    review.candidates.forEach(person=>{
                        const article=el('article',undefined,'intake-candidate'),details=el('div');
                        const title=el('strong',person.name);title.dir='auto';
                        const dob=person.date_of_birth||panel.dataset.notRecorded;
                        details.append(title,el('p',person.mrn+' · '+dob+(person.birth_date_estimated==='estimated'&&person.date_of_birth?' ('+panel.dataset.estimated+')':'')+' · '+person.sex),el('small',[person.father_name,person.province,person.phone_match?panel.dataset.phoneMatch:'',person.registry_state&&person.registry_state!=='active'?person.registry_state:''].filter(Boolean).join(' · ')));
                        const link=el('a',panel.dataset.open,'button compact');
                        link.href='/modules/patients/'+Number(person.id);
                        article.append(details,link);results.append(article);
                    });
                    more.hidden=!review.more;setAck(review.candidates.length>0);
                    status.textContent=review.candidates.length?panel.dataset.found:panel.dataset.none;
                }catch(error){if(request===controller&&error.name!=='AbortError')status.textContent=panel.dataset.failed;}
                finally{if(request===controller){request=null;check.disabled=!field('name').value.trim();delete check.dataset.hmisLoading;check.removeAttribute('aria-busy');}}
            });
        }
        const dob=field('date_of_birth'),accuracy=field('birth_date_estimated'),age=form.querySelector('[data-age-preview]');
        const updateAge=()=>{
            if(!age||!dob?.value){if(age)age.textContent='';return;}
            // Informational age only, using the form's server-supplied Kabul date.
            const today=(dob.max||'').split('-').map(Number),birth=dob.value.split('-').map(Number);
            if(today.length!==3||birth.length!==3||dob.value>dob.max){age.textContent='';return;}
            let years=today[0]-birth[0];
            if(today[1]<birth[1]||(today[1]===birth[1]&&today[2]<birth[2]))years--;
            age.textContent=years>=0&&accuracy.value!=='unknown'?(accuracy.value==='estimated'?age.dataset.estimated:age.dataset.age)+': '+years+' '+age.dataset.years:'';
        };
        dob?.addEventListener('change',updateAge);accuracy?.addEventListener('change',updateAge);updateAge();
    }
    if(form.dataset.intake==='admissions'){
        const patient=field('patient_id'),bed=field('bed_id'),doctor=field('doctor_id'),confirm=field('_admission_confirm');
        const patientCopy=form.querySelector('[data-patient-copy]'),bedCopy=form.querySelector('[data-bed-copy]');
        const patientText=patientCopy.closest('[data-selected-patient]').dataset,bedText=bedCopy.closest('[data-selected-bed]').dataset;
        const active=form.querySelector('[data-active-admission]'),activeLink=form.querySelector('[data-active-link]');
        let request;
        const refresh=async()=>{
            request?.abort();
            const controller=new AbortController();request=controller;
            confirm.checked=false;
            confirm.dispatchEvent(new Event('change',{bubbles:true}));
            active.hidden=true;activeLink.removeAttribute('href');
            patientCopy.textContent=patient.value?patientText.checking:patientText.idle;
            bedCopy.textContent=bed.value?bedText.checking:bedText.idle;
            if(!patient.value&&!bed.value)return;
            try{
                const context=await post('/intake/admission-context',{patient_id:patient.value,bed_id:bed.value},controller.signal);
                if(request!==controller||controller.signal.aborted)return;
                if(context.patient){
                    const p=context.patient;
                    patientCopy.replaceChildren(el('strong',p.name),el('p',p.mrn+' · DOB '+(p.date_of_birth||patientText.notRecorded)+(p.birth_date_estimated==='estimated'&&p.date_of_birth?' ('+patientText.estimated+')':'')+' · '+p.sex));
                }else if(patient.value)patientCopy.textContent=patientText.missing;
                if(context.active){active.hidden=false;activeLink.href='/modules/admissions/'+Number(context.active.id);}
                if(context.bed){
                    const b=context.bed;
                    bedCopy.replaceChildren(el('strong',b.label+' · '+b.ward+' · '+b.department),el('p',Number(b.available)===1?bedText.available:bedText.unavailable));
                }else if(bed.value)bedCopy.textContent=bedText.missing;
            }catch(error){
                if(request===controller&&error.name!=='AbortError'){
                    if(patient.value)patientCopy.textContent=patientText.failed;
                    if(bed.value)bedCopy.textContent=bedText.failed;
                }
            }
        };
        patient.addEventListener('change',refresh);bed.addEventListener('change',refresh);
        doctor.addEventListener('change',()=>{confirm.checked=false;confirm.dispatchEvent(new Event('change',{bubbles:true}));});
    }
})();
