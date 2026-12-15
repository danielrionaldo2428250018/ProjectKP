(() => {
  const form=document.getElementById('outside-form'); if(!form)return;
  const status=document.getElementById('location-status'), button=document.getElementById('get-location');
  let capturedAt=0;
  button.addEventListener('click',()=>{
    capturedAt=0;document.getElementById('latitude').value='';document.getElementById('longitude').value='';document.getElementById('location-map').hidden=true;
    if(!navigator.geolocation){status.textContent='Browser belum mendukung lokasi.';return;}
    button.disabled=true;status.textContent='Mengambil lokasi…';
    navigator.geolocation.getCurrentPosition(position=>{
      const {latitude,longitude,accuracy}=position.coords;
      document.getElementById('latitude').value=latitude;document.getElementById('longitude').value=longitude;document.getElementById('accuracy').value=Number.isFinite(accuracy)?accuracy:'';
      const link=document.getElementById('location-map');link.href=`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(latitude+','+longitude)}`;link.hidden=false;
      capturedAt=Date.now();status.textContent=`Lokasi siap · perkiraan akurasi ${Math.round(accuracy)} meter.`;button.disabled=false;
    },()=>{status.textContent='Lokasi gagal diambil. Izinkan lokasi, aktifkan GPS, lalu coba lagi.';button.disabled=false;},{enableHighAccuracy:true,maximumAge:0,timeout:20000});
  });
  for(const name of ['selfie','work']){
    const input=document.getElementById(name),preview=document.getElementById(name+'-preview');let previous;
    input.addEventListener('change',()=>{if(previous)URL.revokeObjectURL(previous);preview.hidden=true;const file=input.files[0];if(!file)return;
      if(!['image/jpeg','image/png'].includes(file.type)||file.size>5*1024*1024){input.value='';status.textContent='Gunakan foto JPEG/PNG maksimal 5 MB.';return;}
      previous=URL.createObjectURL(file);preview.src=previous;preview.hidden=false;
    });
  }
  form.addEventListener('submit',event=>{
    if(!capturedAt || Date.now()-capturedAt>300000){event.preventDefault();status.textContent='Ambil ulang lokasi sebelum mengirim.';return;}
    document.getElementById('outside-submit').disabled=true;
    document.getElementById('outside-submit').textContent='Menyimpan…';
  });
})();
