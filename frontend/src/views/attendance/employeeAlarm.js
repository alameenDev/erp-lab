// Sound is opt-in and restricted to a visible page; never pretend to be a background alarm.
export function createEmployeeAlarm({win=window,doc=document,nav=navigator}={}){
 let context,timer,oscillator;
 function stop(){win.clearInterval(timer);timer=null;try{oscillator?.stop();}catch{}oscillator=null;nav.vibrate?.(0);}
 function beep(){if(doc.visibilityState!=='visible'){stop();return;}if(context?.state!=='running')return;
  const gain=context.createGain();oscillator=context.createOscillator();oscillator.type='sine';oscillator.frequency.value=740;gain.gain.setValueAtTime(0.07,context.currentTime);gain.gain.exponentialRampToValueAtTime(0.001,context.currentTime+0.45);oscillator.connect(gain);gain.connect(context.destination);oscillator.start();oscillator.stop(context.currentTime+0.5);oscillator.onended=()=>gain.disconnect();nav.vibrate?.([200,100,200]);
 }
 return {async enable(){const Audio=win.AudioContext||win.webkitAudioContext;if(!Audio)throw new Error('المتصفح لا يدعم صوت التنبيه داخل البوابة.');context??=new Audio();await context.resume();if(context.state!=='running')throw new Error('اسمح بتشغيل الصوت ثم حاول مجدداً.');beep();},start(){stop();if(!context||doc.visibilityState!=='visible')return;beep();timer=win.setInterval(beep,2000);},stop,dispose(){stop();context?.close().catch(()=>{});}};
}
