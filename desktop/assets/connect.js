const form=document.querySelector('form');
form.onsubmit=async e=>{
 e.preventDefault();
 const button=form.querySelector('button');
 button.disabled=true;
 form.querySelector('output').textContent='جاري التحقق…';
 try{form.querySelector('output').textContent=await window.connectLab(Object.fromEntries(new FormData(form)))}
 finally{button.disabled=false}
};