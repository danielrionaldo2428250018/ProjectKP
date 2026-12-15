(() => {
 const form=document.getElementById('chat-form');if(!form)return;
 document.querySelectorAll('[data-question]').forEach(button=>button.addEventListener('click',()=>{document.getElementById('question').value=button.dataset.question;}));
 form.addEventListener('submit',async event=>{event.preventDefault();const button=form.querySelector('[type=submit]');button.disabled=true;
 const scope=document.getElementById('chat-scope');scope.textContent='';
 const result=document.getElementById('chat-result'),status=document.getElementById('chat-status'),answer=document.getElementById('chat-answer'),list=document.getElementById('chat-people'),aiBlock=document.getElementById('chat-ai-block');result.hidden=false;status.textContent='Membaca laporan…';answer.textContent='';list.replaceChildren();aiBlock.hidden=true;
 try {const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{Accept:'application/json'}});if(response.redirected)throw new Error('Sesi berakhir. Muat ulang halaman dan login kembali.');const data=await response.json();if(!response.ok)throw new Error(data.error||'Laporan belum tersedia.');
 scope.textContent=`Laporan: ${data.scope.label}`;
 status.textContent=`${data.from} s.d. ${data.to} · dihitung ${data.generated_at} WIB`;answer.textContent=data.answer;
 for(const person of data.people){const li=document.createElement('li');li.textContent=`${person.name} · ${person.date}${person.checkin?' · '+person.checkin:''}${person.late_minutes>0?' · terlambat '+person.late_minutes+' menit':''}`;list.append(li);}
 if(data.total>data.people.length){const li=document.createElement('li');li.textContent=`Menampilkan ${data.people.length} dari ${data.total} catatan. Persempit tanggal untuk rincian.`;list.append(li);}
 if(data.ai){aiBlock.hidden=false;document.getElementById('chat-ai').textContent=data.ai;}if(data.notice)status.textContent+=' · '+data.notice;
 }catch(error){status.textContent=error.message||'Tidak dapat membaca jawaban.';}finally{button.disabled=false;}
 });
})();
