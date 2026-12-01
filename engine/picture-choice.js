// Shared DOM controls for picture choices.
function pictureImageNode(image) {
    const img=document.createElement('img'); img.alt=image.alt;
    img.src='../api/question-image.php?file='+encodeURIComponent(image.file);
    img.addEventListener('error',()=>{ img.alt='Bilden kunde inte laddas. '+image.alt; });
    return img;
}

function pictureChoiceNode(choice,index) {
    const button=document.createElement('button'); button.className='choice'; button.dataset.id=choice.id;
    button.setAttribute('aria-pressed','false'); button.setAttribute('aria-label',`Bild ${index+1}: ${choice.image.alt}`);
    const image=pictureImageNode(choice.image);
    const crop=choice.image.crop||{x:50,y:50,zoom:100};
    image.style.setProperty('--crop-x',crop.x+'%');
    image.style.setProperty('--crop-y',crop.y+'%');
    image.style.setProperty('--crop-zoom',String(crop.zoom/100));
    button.append(image);
    const status=document.createElement('span'); status.className='choice-status'; button.append(status);
    button.type = 'button';
    return button;
}
