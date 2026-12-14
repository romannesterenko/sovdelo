'use strict';
const needsForm=document.querySelector('.needs-page form[method="post"]');
if(needsForm){const status=needsForm.querySelector('[name="status"]');const details=needsForm.querySelector('details');const reveal=()=>{if(status.value==='ordered')details.open=true;};status.addEventListener('change',reveal);reveal();}
