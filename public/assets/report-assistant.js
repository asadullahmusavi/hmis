'use strict';

/* Local reporting UI. Prompts/results stay in page memory. No external calls,
 * localStorage, sessionStorage, generated HTML injection or executable SQL. */
(() => {
    const dialog=document.querySelector('[data-assistant-dialog]');
    const launch=document.querySelector('[data-assistant-launch]');
    let resetDialog=null, returnFocus=null;
    const node=(tag,text,cls)=>{
        const element=document.createElement(tag);
        if(text!==undefined)element.textContent=String(text);
        if(cls)element.className=cls;
        return element;
    };

    document.querySelectorAll('[data-assistant-workspace]').forEach(workspace=>{
        const form=workspace.querySelector('[data-assistant-query-form]');
        const input=workspace.querySelector('[data-assistant-query]');
        const submit=workspace.querySelector('[data-assistant-submit]');
        const status=workspace.querySelector('[data-assistant-status]');
        const error=workspace.querySelector('[data-assistant-error]');
        const result=workspace.querySelector('[data-assistant-result]');
        const period=workspace.querySelector('[data-assistant-period]');
        const content=workspace.querySelector('[data-assistant-content]');
        const download=workspace.querySelector('[data-assistant-download]');
        const examples=[...workspace.querySelectorAll('[data-assistant-example]')];
        const copy=workspace.dataset;
        let pending=null, report=null;

        const busy=value=>{
            if(value)form.setAttribute('aria-busy','true');else form.removeAttribute('aria-busy');
            submit.disabled=value;
            input.readOnly=value;
            examples.forEach(button=>{button.disabled=value;});
            if(value){submit.dataset.hmisLoading='';submit.setAttribute('aria-busy','true');}
            else {delete submit.dataset.hmisLoading;submit.removeAttribute('aria-busy');}
        };
        const clearResult=()=>{
            report=null;result.hidden=true;download.hidden=true;content.replaceChildren();period.textContent='';
        };
        const reset=()=>{
            const current=pending;pending=null;current?.abort();
            busy(false);input.value='';status.textContent='';error.hidden=true;error.textContent='';clearResult();
        };
        const render=data=>{
            report=data;
            period.textContent=data.start+' — '+data.end+' · '+data.timezone;
            const metrics=node('div',undefined,'assistant-metrics');
            data.metrics.forEach(metric=>{
                const card=node('div',undefined,'assistant-metric');
                const value=node('strong',metric.display);value.dir='ltr';
                card.append(node('span',metric.label),value);metrics.append(card);
            });
            content.append(metrics);
            if(data.appointment_statuses.length){
                const states=node('div',undefined,'assistant-status-grid');
                data.appointment_statuses.forEach(state=>{
                    const card=node('div');card.append(node('span',state.label),node('strong',state.total,'numeric'));states.append(card);
                });
                content.append(node('h4',copy.breakdown),states);
            }
            const scroll=node('div',undefined,'assistant-table-scroll');
            scroll.tabIndex=0;scroll.setAttribute('role','region');scroll.setAttribute('aria-label',copy.daily);
            const table=node('table'),head=node('thead'),hr=node('tr');
            [copy.date,...data.metrics.map(metric=>metric.label)].forEach(label=>{const th=node('th',label);th.scope='col';hr.append(th);});
            head.append(hr);table.append(head);
            const body=node('tbody');
            data.days.forEach(day=>{
                const row=node('tr'),label=node('th',day.date);label.scope='row';label.dir='ltr';row.append(label);
                day.display.forEach(value=>{const cell=node('td',value);cell.dir='ltr';row.append(cell);});body.append(row);
            });
            table.append(body);
            const foot=node('tfoot'),totalRow=node('tr'),totalLabel=node('th',copy.total);
            totalLabel.scope='row';totalRow.append(totalLabel);
            data.metrics.forEach(metric=>{const cell=node('td',metric.display);cell.dir='ltr';totalRow.append(cell);});
            foot.append(totalRow);table.append(foot);scroll.append(table);
            content.append(node('h4',copy.daily),scroll);
            const notes=node('div',undefined,'assistant-report-notes'),list=node('ul');
            data.notes.forEach(note=>list.append(node('li',note)));
            notes.append(node('h4',copy.notes),list,node('p',copy.generated+': '+data.generated_at+' · '+copy.source));
            content.append(notes);result.hidden=false;download.hidden=false;
        };
        // An exact export of the displayed snapshot; never export user text.
        download.addEventListener('click',()=>{
            if(!report)return;
            const rows=[
                [copy.range,report.start,report.end,report.timezone],
                [copy.date,...report.metrics.map(metric=>metric.label)],
                ...report.days.map(day=>[day.date,...report.metrics.map(metric=>metric.money?(day.values[metric.key]/100).toFixed(2):day.values[metric.key])]),
                [copy.total,...report.metrics.map(metric=>metric.money?(metric.total/100).toFixed(2):metric.total)]
            ];
            if(report.appointment_statuses.length){
                rows.push([], [copy.breakdown,copy.total],...report.appointment_statuses.map(item=>[item.label,item.total]));
            }
            rows.push([], [copy.generated,report.generated_at],...report.notes.map(note=>[note]));
            const csvCell=value=>'"'+String(value).replace(/"/g,'""')+'"';
            const blob=new Blob(['\uFEFF'+rows.map(row=>row.map(csvCell).join(',')).join('\r\n')+'\r\n'],{type:'text/csv;charset=utf-8'});
            const url=URL.createObjectURL(blob),link=node('a');
            link.href=url;link.download='hmis-report-'+report.start+'-'+report.end+'.csv';
            document.body.append(link);link.click();link.remove();window.setTimeout(()=>URL.revokeObjectURL(url),1000);
        });

        examples.forEach(button=>button.addEventListener('click',()=>{
            if(pending)return;
            input.value=button.dataset.assistantExample;input.focus();
        }));
        input.addEventListener('keydown',event=>{
            if(event.key==='Enter'&&(event.ctrlKey||event.metaKey)){event.preventDefault();form.requestSubmit(submit);}
        });
        form.addEventListener('submit',async event=>{
            event.preventDefault();
            if(pending||!form.reportValidity())return;
            clearResult();error.hidden=true;error.textContent='';status.textContent=copy.working;
            const controller=new AbortController();pending=controller;
            const payload=new URLSearchParams(new FormData(form));
            busy(true);let timedOut=false,serverMessage='';
            const timer=window.setTimeout(()=>{timedOut=true;controller.abort();},20000);
            try{
                const response=await fetch(form.action,{method:'POST',body:payload,signal:controller.signal,redirect:'error',headers:{Accept:'application/json'}});
                if(!response.headers.get('content-type')?.includes('application/json'))throw new Error(copy.failed);
                const answer=await response.json();
                if(pending!==controller)return;
                if(!response.ok||!answer.ok){serverMessage=typeof answer.message==='string'?answer.message:copy.failed;throw new Error(copy.failed);}
                render(answer.report);status.textContent=copy.ready;
            }catch(problem){
                if(pending!==controller)return;
                status.textContent='';
                error.textContent=timedOut?copy.timeout:(serverMessage||copy.failed);
                error.hidden=false;
            }finally{
                window.clearTimeout(timer);
                if(pending===controller){pending=null;busy(false);}
            }
        });
        if(dialog?.contains(workspace))resetDialog=reset;
    });

    if(dialog&&launch&&typeof dialog.showModal==='function'){
        launch.setAttribute('aria-haspopup','dialog');launch.setAttribute('aria-controls',dialog.id);
        launch.addEventListener('click',event=>{
            if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.altKey||event.shiftKey)return;
            if(document.querySelector('dialog[open]'))return;
            event.preventDefault();returnFocus=launch;dialog.showModal();
            dialog.querySelector('[data-assistant-query]').focus({preventScroll:true});
        });
        dialog.querySelector('[data-assistant-close]').addEventListener('click',()=>{resetDialog?.();dialog.close();});
        dialog.addEventListener('cancel',()=>resetDialog?.());
        dialog.addEventListener('close',()=>{
            resetDialog?.();
            if(returnFocus?.isConnected)returnFocus.focus({preventScroll:true});
            returnFocus=null;
        });
        window.addEventListener('pageshow',event=>{if(event.persisted&&dialog.open)dialog.close();});
    }
})();
