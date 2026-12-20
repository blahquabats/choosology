function count(array)
{
    if (typeof ChoosologyUtils !== "undefined" && ChoosologyUtils.count) {
        return ChoosologyUtils.count(array);
    }
    var c = 0;
    for(i in array) // in returns key, not object
        if(array[i] != undefined)
            c++;

return c;
}

function strip_tags(input, allowed) {
  if (typeof ChoosologyUtils !== "undefined" && ChoosologyUtils.stripTags) {
    return ChoosologyUtils.stripTags(input, allowed);
  }
  allowed = (((allowed || '') + '')
    .toLowerCase()
    .match(/<[a-z][a-z0-9]*>/g) || [])
    .join(''); // making sure the allowed arg is a string containing only tags in lowercase (<a><b><c>)
  var tags = /<\/?([a-z][a-z0-9]*)\b[^>]*>/gi,
    commentsAndPhpTags = /<!--[\s\S]*?-->|<\?(?:php)?[\s\S]*?\?>/gi;
  return input.replace(commentsAndPhpTags, '')
    .replace(tags, function($0, $1) {
      return allowed.indexOf('<' + $1.toLowerCase() + '>') > -1 ? $0 : '';
    });
}
var decodeEntities = (function () {
        //create a new html document (doesn't execute script tags in child elements)
        var doc = document.implementation.createHTMLDocument("");
        var element = doc.createElement('div');

        function getText(str) {
            element.innerHTML = str;
            str = element.textContent;
            element.textContent = '';
            return str;
        }

        function decodeHTMLEntities(str) {
            if (str && typeof str === 'string') {
                var x = getText(str);
                while (str !== x) {
                    str = x;
                    x = getText(x);
                }
                return x;
            }
        }
        return decodeHTMLEntities;
    })();

function nicedatetime(datetime)
{
    var when = datetime instanceof Date ? datetime : new Date(datetime);
    if (!when || isNaN(when.getTime()) || when.getTime() < 86400000) {
        return "";
    }
    var datePat = (window.CHOOSOLOGY_DATE_FMT === "dmy") ? "dd/MM/yyyy" : "MM/dd/yyyy";
    return $.format.date(when, "h:mma on " + datePat).toLowerCase();
}

function degreesToRadians(degrees) 
{
    if (typeof ChoosologyUtils !== "undefined" && ChoosologyUtils.degreesToRadians) {
        return ChoosologyUtils.degreesToRadians(degrees);
    }
    return (Math.PI/180) * degrees;
}

function highlightStars(num, id)
{
    var c=1;

    while (c<=5) //clear all
    {
        $(".avgstar"+c+"#stavg"+c+"-"+id).css({'width' : "0%"});
        
        c++;
    }
    c=1;
    while (c<=num)
    {
        $(".ratingstar"+c+"#st"+c+"-"+id).attr("src","images/icons/ratings/star-o.png");
        c++;
    }


}
function showAvgStars(id)
{
    var avg=$(".starsrating"+id).val();
    var c=1;
    while (c<=5) //clear all
    {
        $(".ratingstar"+c+"#st"+c+"-"+id).attr("src","images/icons/ratings/star-n.png");
        c++;
    }
    var oavg=avg;
    avg=parseFloat(avg);
    c=1;
    if(avg===0)
    {
        $(".rateresponse"+id).html(i18n.th("reader.rating.not_enough"));
        return false;
    }
    while (c<=parseInt(avg)) //show avg amount
    {
        $(".avgstar"+c+"#stavg"+c+"-"+id).css({'width' : "100%"});
        c++;
    }
    c--;
    avg=avg-parseFloat(c);
    avg=Math.round(avg*100.00);
    if(c<5)
    {
        $(".avgstar"+(c+1)+"#stavg"+(c+1)+"-"+id).css({'width' : avg+"%"});
    }
    var countLabel = $(".rateresponse"+id).attr("data-count-label") || "";
    $(".rateresponse"+id).html(i18n.th("reader.rating.average_stars", { average: oavg }) + (countLabel ? " · " + $("<span>").text(countLabel).html() : ""));
}

function sendRating(stid,id,sid)
{
   
	$(".starsloading"+id).show();
	var rating=stid;
	if(id>0 && stid>0)
	{
	$.ajax({
       url: "ratjax.php",
       dataType: "xml",
       data: {rating: rating,
       adv: id,
       screen: sid}
    })
    .done(function(text)
    {
        
        var response = text;
        
        var xml = $( response );
        var id = xml.find("advid"),
        success = xml.find("success"),
        rating = xml.find("rating"),
        myrating = xml.find("myrating"),
        num = xml.find("number");
        id = id.text();
        $(".starsrating"+id).val(rating.text());
        if (xml.find("countlabel").length) {
            $(".rateresponse"+id).attr("data-count-label", xml.find("countlabel").text());
        }
        
        $(".starsloading"+id).hide();
        showAvgStars(id);
        var rr=$(".rateresponse"+id);
		var ry=$(".rateyours"+id);
		
		if(success.text()=="1") 
        {
            rr.html(i18n.th("reader.rating.thanks"));
            ry.html(i18n.th("reader.rating.yours_stars", { rating: myrating.text() }));
        }
			else 
        {
            rr.html(i18n.th("reader.rating.failed"));
            ry.html("");
        } 
    });   
	}
	else showAlert(i18n.t("reader.rating.send_error"), "error");

	}


function showAlert(message, type)
{
    if(!type) type='info';
    var ab = $("#alertbox");
    switch (type)
    {
    case "error":
        ab.css("background-color","#ff6666");
        break;
    case "success":
        ab.css("background-color","#66ff66");
        break;
    case "warning":
        ab.css("background-color","#ffff66");
        break;
    case "info":
    case "default":
    break;
    }
    ab.html(message);
    ab.slideDown("slow", function() {
        setTimeout(function(){
            ab.slideUp("slow");
            }, 2000);
        });
}

function checkCATextArea(element, forb)
{
    if(element.value=='Enter your comment here...' && forb=='f') 
    {
      element.value='';
      element.className = 'CAtextarea';
      //removeClass(element,'empty');
    }
    else if(element.value==='' && forb=='b')
    {
      element.value='Enter your comment here...';
      element.className = 'CAtextarea empty';
      //addClass(element,'empty');
    }
}

function submitCAComment(name, screen)
{
   if(!screen) screen = 0;
   //document.getElementById('CAloader'+name).style.display='block';
   var area=$('#CAtext'+name);
   var desc=area.val().replace(/^\s\s*/, '').replace(/\s\s*$/, '').replace(/(\\r\\n|\\n|\\r)/gm,'<br />');
   var post='text='+desc;
   
   $.ajax({
        url: 'ajax/fetchcomments.php?name='+name+'&screen='+screen+'&page=1',
        type: "post",
        dataType: 'xml',
        data: {
            text: desc
            }
    }).done(loadCommentsResponse);
   
}


function deleteCAComment(cid, which)
{
   if (!confirm('Are you sure you want to delete this?')) return false;
   document.getElementById('CAloader'+which).style.display='block';
    $.ajax({
        url: 'ajax/fetchcomments.php',
        type: 'get',
        dataType: 'xml',
        data: {
            name: which,
            delete: 1,
            cid: cid
            }
    }).done(loadCommentsResponse);
}

function loadCommentsResponse(response)
{
        xmlResponse=response;
         xmlDocEl=xmlResponse.documentElement;
         var comments=xmlDocEl.getElementsByTagName('comments');
         //comments=comments[0].firstChild.data;
         var id=xmlDocEl.getElementsByTagName('id');
         if(id) id=id[0].firstChild.data;
    	 var num=xmlDocEl.getElementsByTagName('num');
         if(num) num=num[0].firstChild.data;
         var page=xmlDocEl.getElementsByTagName('page');
         if(page) page=parseInt(page[0].firstChild.data);
         var errmes=xmlDocEl.getElementsByTagName('error');
         if(errmes) errmes=errmes[0].firstChild.data;
         var pagesize=xmlDocEl.getElementsByTagName('pagesize');
         if(pagesize) pagesize=pagesize[0].firstChild.data;
         
        if(xmlDocEl.getElementsByTagName('insertion')) 
        {
            var insertion=xmlDocEl.getElementsByTagName('insertion');
            insertion=insertion[0].firstChild.data;
        }
          else
        {
            var insertion=0;
        }

         if(xmlDocEl.getElementsByTagName('deletion'))
        {
         var deletion=xmlDocEl.getElementsByTagName('deletion');
         deletion=deletion[0].firstChild.data;
        }
          else
        {
            var deletion=0;
        }

        if(deletion != 0)
        {
            if(deletion==-1)
            {
                showAlert(errmes, "error");
            }
            else
            {
                showAlert("Comment deleted!", "success");
            }
        }

       if(insertion != 0) 
       {
    
            if(insertion==-1) 
            {
              showAlert(errmes, "error");
            }
            else 
            {
              showAlert("Comment posted!");
            }
            document.getElementById('CAtext'+id).value='';
            document.getElementById('CAtext'+id).focus();
            document.getElementById('CAtext'+id).blur();
        }
         document.getElementById('CAcommentsnextpage'+id).innerHTML='';
         document.getElementById('CAcommentslastpage'+id).innerHTML='';
         document.getElementById('CAcommentscountfull'+id).innerHTML='';
         var holder = document.getElementById('CAcommentsholder'+id);
         if (holder) holder.innerHTML='';
         for (var ci = 0; ci < comments.length; ci++)
         {
            if(!comments[ci] || !comments[ci].firstChild) continue;
            if (holder) holder.innerHTML += comments[ci].firstChild.data;
         }
         
          if(num !== 0) document.getElementById('CAcommentscountbegin'+id).innerHTML=1+((page-1)*pagesize)+' to ';
          if(page > 1) {
            var _sc=(document.querySelector(".CAcomments[data-ca-board='"+id+"']")||{getAttribute:function(){return 0;}}).getAttribute('data-screen')||0;
            document.getElementById('CAcommentslastpage'+id).innerHTML='<small><a onclick="loadComments(\''+id+'\', '+(page-1)+', '+_sc+')"><- Newer</a></small>';
          }

     if(num == 0)
      {
        document.getElementById('CAcommentscountbegin'+id).innerHTML='';
        document.getElementById('CAcommentscountend'+id).innerHTML='';
        document.getElementById('CAcommentscountfull'+id).innerHTML='';
        document.getElementById('CAcommentsnextpage'+id).innerHTML='';
      }

     if(num>0)
     { 
      if(page*pagesize<num) // if end of the page is less than the total
      {
         document.getElementById('CAcommentscountend'+id).innerHTML=page*pagesize;
         var _sc2=(document.querySelector(".CAcomments[data-ca-board='"+id+"']")||{getAttribute:function(){return 0;}}).getAttribute('data-screen')||0;
         document.getElementById('CAcommentsnextpage'+id).innerHTML='<small><a onclick="loadComments(\''+id+'\', '+(page+1)+', '+_sc2+')">Older -></a></small>';
      }
      else
      {
         document.getElementById('CAcommentscountend'+id).innerHTML=num;
      }
           }
         if(num > pagesize)
         {
      document.getElementById('CAcommentscountfull'+id).innerHTML=' of '+num;
      
   }
   if(document.getElementById('CAloader'+id)) document.getElementById('CAloader'+id).style.display='none';
}
         
function loadComments(name, page, screen)
{
    if(!page) page=1;
    if(typeof screen === 'undefined' || screen === null || screen === '') {
        var el = document.querySelector(".CAcomments[data-ca-board='"+name+"']");
        screen = el ? (el.getAttribute('data-screen') || 0) : 0;
    }
    $.ajax({
    url: 'ajax/fetchcomments.php',
    type: 'GET',
    dataType: 'xml',
    data: {
        name: name,
        page: page,
        screen: screen
        }
}).done(loadCommentsResponse);

}

function decodeEntities(input) 
{
    var y = document.createElement('textarea');
    y.innerHTML = input;
    y.innerHTML = y.value;
    return y.value.replace(/(<([^>]+)>)/ig,"");
}

function choosologyUrlSafeGlobal(path) {
    if (typeof ChoosologyUtils !== "undefined" && ChoosologyUtils.urlSafe) {
        return ChoosologyUtils.urlSafe(path);
    }
    if (typeof choosologyUrl === "function") {
        return choosologyUrl(path);
    }
    path = String(path || "").replace(/^\//, "");
    return path ? ("/" + path) : "/";
}

/**
 * Create a new experiment from My Office (or elsewhere) and open the graph editor.
 */
function makeNewExperiment(title, options) {
    options = options || {};
    title = String(title || "").trim();
    if (typeof ChoosologyUtils !== "undefined" && ChoosologyUtils.isValidExperimentTitle) {
        if (!ChoosologyUtils.isValidExperimentTitle(title)) {
            if (typeof showAlert === "function") {
                showAlert(i18n.t("editor.experiments.name_required"), "error");
            }
            return;
        }
    } else if (!title) {
        if (typeof showAlert === "function") {
            showAlert(i18n.t("editor.experiments.name_required"), "error");
        }
        return;
    }
    var $btn = options.button ? $(options.button) : $(".ms-e-new-experiment-button:visible");
    if ($btn.length) {
        $btn.css("pointer-events", "none").addClass("fgreen");
    }
    $.ajax({
        type: "POST",
        url: choosologyUrlSafeGlobal("ajax/newadventure.php"),
        contentType: "application/json; charset=utf-8",
        dataType: "json",
        data: JSON.stringify({ title: title })
    }).done(function (res) {
        if ($btn.length) {
            $btn.css("pointer-events", "").removeClass("fgreen");
        }
        if (res && res.ok && res.id) {
            if (typeof showAlert === "function") {
                showAlert(i18n.t(options.openSettings ? "editor.experiments.created_settings" : "editor.experiments.created_editor"), "success");
            }
            if (options.openSettings && window.sessionStorage) {
                try {
                    window.sessionStorage.setItem("choosologyOpenSettingsForAdvid", String(res.id));
                } catch (err) {
                    /* Ignore private browsing / storage failures; the editor still opens. */
                }
            }
            window.location.href = "#/edit/" + res.id;
            return;
        }
        if (typeof showAlert === "function") {
            showAlert((res && res.error) ? res.error : i18n.t("editor.experiments.create_failed"), "error");
        }
    }).fail(function (xhr) {
        if ($btn.length) {
            $btn.css("pointer-events", "").removeClass("fgreen");
        }
        var msg = i18n.t("editor.experiments.create_failed");
        if (xhr.responseJSON && xhr.responseJSON.error) {
            msg = xhr.responseJSON.error;
        }
        if (typeof showAlert === "function") {
            showAlert(msg, "error");
        }
    });
}

function listenToEdit()
{
    $(function() {
       $(".editadvbutton").off("click.choosologyEdit").on("click.choosologyEdit", function(e){
           
           var advid = $(this).attr("data-advid");
            location.href='#/edit/'+advid;
            e.stopPropagation();
       });
       $(".deleteadvbutton").off("click.choosologyDelete").on("click.choosologyDelete", function(e){
            e.preventDefault();
            e.stopPropagation();
            var $btn = $(this);
            var advid = $btn.attr("data-advid");
            var title = $btn.closest(".miniflag").find(".miniflag-title").text().trim();
            var prompt = title ? i18n.t("editor.experiments.delete_confirm", { title: title }) : i18n.t("editor.experiments.delete_confirm_untitled");
            if (!advid || !window.confirm(prompt)) {
                return false;
            }
            $btn.css("pointer-events", "none").text("...");
            $.ajax({
                type: "POST",
                url: choosologyUrlSafeGlobal("ajax/deleteadventure.php"),
                contentType: "application/json; charset=utf-8",
                dataType: "json",
                data: JSON.stringify({ advid: advid })
            }).done(function(res) {
                if (res && res.ok) {
                    if (typeof showAlert === "function") {
                        showAlert(i18n.t("editor.experiments.deleted"), "success");
                    }
                    var $panel = $btn.closest(".intabs").parent();
                    if ($panel.length) {
                        $panel.load(choosologyUrlSafeGlobal("mystuff/experiments.php"));
                    } else {
                        $btn.closest(".miniflag").fadeOut(200, function() {
                            $(this).remove();
                        });
                    }
                    return;
                }
                $btn.css("pointer-events", "").text("X");
                if (typeof showAlert === "function") {
                    showAlert((res && res.error) ? res.error : i18n.t("editor.experiments.delete_failed"), "error");
                }
            }).fail(function(xhr) {
                $btn.css("pointer-events", "").text("X");
                var msg = i18n.t("editor.experiments.delete_failed");
                if (xhr.responseJSON && xhr.responseJSON.error) {
                    msg = xhr.responseJSON.error;
                }
                if (typeof showAlert === "function") {
                    showAlert(msg, "error");
                }
            });
            return false;
       });
    });
}

$(window).on("scroll", function () { 
  window.scrollTo(0,0);
});