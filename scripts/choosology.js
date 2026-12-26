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
       type: "POST",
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
    }).fail(function() {
        $(".starsloading"+id).hide();
        $(".rateresponse"+id).html(i18n.th("reader.rating.failed"));
    });
	}
	else showAlert(i18n.t("reader.rating.send_error"), "error");

	}


/* What to show where a page was to go when it failed: the server's own words (lib/errors.php), else ours. */
function loadErrorHtml(xhr)
{
    var sent = xhr && xhr.responseText ? $("<div>").append($.parseHTML(xhr.responseText)).find(".site-error")[0] : null;
    return sent ? sent.outerHTML : "<div class='site-error' role='alert'><p>" + window.i18n.th('common.error.window') + "</p></div>";
}

/* The reason a save failed, when the server gave one. */
function requestErrorText(xhr)
{
    var said = xhr && xhr.responseJSON && xhr.responseJSON.error;
    return typeof said === "string" && said !== "" ? said : window.i18n.t('common.network_error');
}

/* Show where the focus is once someone moves by keyboard, and stop at the next click (html.by-keyboard). */
document.addEventListener("keydown", function (e) {
    if (e.key === "Tab" || /^Arrow/.test(e.key)) document.documentElement.classList.add("by-keyboard");
}, true);
document.addEventListener("pointerdown", function () {
    document.documentElement.classList.remove("by-keyboard");
}, true);

/* Comments boxes (lib/comment-box.php): every form and page button goes to ajax/fetchcomments.php,
   which answers with the page of comments to show. */
function commentsSend($from, type, data, done)
{
    var $box = $from.closest("[data-comments]");
    var $buttons = $from.find("button").addBack("button").prop("disabled", true);
    $.ajax({ url: "ajax/fetchcomments.php", type: type, dataType: "json", data: data })
        .done(function (res) {
            if (!res || !res.ok) {
                showAlert((res && res.error) || window.i18n.t("common.network_error"), "error");
                return;
            }
            $box.find(".comments-page").replaceWith(res.html);
            if (res.said) showAlert(res.said, "success");
            if (done) done($box);
        })
        .fail(function (xhr) { showAlert(requestErrorText(xhr), "error"); })
        .always(function () { $buttons.prop("disabled", false); });
}

$(document)
    .on("submit", "[data-comments-form]", function (e) {
        e.preventDefault();
        var $form = $(this);
        var $area = $form.find("textarea");
        if (String($area.val()).trim() === "") {
            showAlert(window.i18n.t("messages.comments.nothing"), "error");
            return;
        }
        commentsSend($form, "POST", $form.serializeArray(), function () { $area.val("").trigger("input"); });
    })
    .on("input", "[data-comments-form] textarea", function () {
        $(this).closest("form").find("[data-comments-left]").text(this.value === ""
            ? window.i18n.t("messages.comments.max")
            : window.i18n.t("messages.comments.left", { n: Math.max(0, this.maxLength - this.value.length) }));
    })
    .on("submit", "[data-comments] [data-comment-undo]", function (e) {
        e.preventDefault();
        commentsSend($(this), "POST", $(this).serializeArray());
    })
    .on("click", "[data-comments-to]", function () {
        var $box = $(this).closest("[data-comments]");
        commentsSend($(this), "GET", { name: $box.attr("data-comments"), screen: $box.attr("data-screen"), page: $(this).attr("data-comments-to") }, function ($b) {
            $b.find(".comments-page")[0].scrollIntoView({ block: "start" });
        });
    });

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
    var $btn = options.button ? $(options.button) : $();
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
    });
}

$(window).on("scroll", function () { 
  window.scrollTo(0,0);
});