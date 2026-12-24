// Both the interactive preview and the print view use the same table data.
window.renderReportChart = (host, report) => {
    if (!report.chart || report.chart==='none') return;
    const series=report.series;
    const rows=report.rows.slice(0,24);
    const heading=document.createElement('h3');
    heading.textContent=report.headers[series]+' by '+report.headers[0]+
        (report.rows.length>rows.length?' · First 24 groups':'');
    host.append(heading);
    if (!rows.length) {
        host.append('No matching records.');
        return;
    }
    const values=rows.map(row=>Number(row[series]) || 0);
    const max=Math.max(0,...values), min=Math.min(0,...values);
    const fraction=value=>(value-min)/(max-min || 1);
    const line=report.chart==='line';
    const narrow=window.matchMedia('(max-width:540px)').matches;
    const width=narrow?260:560;
    const barWidth=narrow?142:285;
    const barStart=narrow?0:152;
    const height=line?244:rows.length*(narrow?50:30)+12;
    function draw(parent,tag,attrs={},text='') {
        const el=document.createElementNS('http://www.w3.org/2000/svg',tag);
        for (const [key,value] of Object.entries(attrs)) el.setAttribute(key,value);
        el.textContent=text;
        parent.append(el);
        return el;
    }
    const svg=draw(host,'svg',{viewBox:'0 0 '+width+' '+height,role:'img','aria-label':heading.textContent,fill:'currentColor','font-size':12});
    const short=(s,n)=>s.length>n?s.slice(0,n-1)+'…':s;
    const x=i=>rows.length===1?width/2:58+(width-90)*i/(rows.length-1);
    const y=v=>190-162*fraction(v);
    const accent='#5685ef';
    if (line) {
        for (let i=0;i<=4;i++) {
            const value=min+(max-min)*i/4;
            if (i && !max && !min) break;
            draw(svg,'line',{x1:58,x2:width-32,y1:y(value),y2:y(value),stroke:'currentColor',opacity:.18});
            draw(svg,'text',{x:49,y:y(value)+4,'text-anchor':'end'},value.toLocaleString(undefined,{notation:'compact',maximumFractionDigits:2}));
        }
        if (rows.length>1) draw(svg,'polyline',{points:values.map((v,i)=>x(i)+','+y(v)).join(' '),fill:'none',stroke:accent,'stroke-width':3});
    }
    rows.forEach(([label],i)=>{
        const v=values[i], val=v.toLocaleString(undefined,{maximumFractionDigits:2});
        const group=draw(svg,'g');
        draw(group,'title',{},label+' · '+val);
        if (line) {
            draw(group,'circle',{cx:x(i),cy:y(v),r:5,fill:accent});
            if (rows.length<=(narrow?2:4)) draw(group,'text',{x:x(i),y:y(v)-10,'text-anchor':'middle'},val);
            if (i%Math.ceil(rows.length/(narrow?2:5))===0) draw(group,'text',{x:x(i),y:218,'text-anchor':'middle'},short(label,narrow?8:12));
        } else {
            const top=narrow?50*i+26:30*i+7;
            draw(group,'text',{x:0,y:narrow?top-7:top+14},short(label,narrow?32:18));
            draw(group,'rect',{x:barStart,y:top,width:barWidth,height:17,rx:5,opacity:.09});
            draw(group,'rect',{x:barStart+barWidth*Math.min(fraction(v),fraction(0)),y:top,width:barWidth*Math.abs(fraction(v)-fraction(0)),height:17,rx:5,fill:accent});
            draw(group,'text',{x:width-2,y:top+14,'text-anchor':'end'},val);
        }
    });
};
