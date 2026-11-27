/*
 * Integration in FormaLMS TinyMce editor
 * TinyMCE itself is static/tinymce.min.js, loaded by base.html.twig
 */

//tinyMCE
//tinymce.baseURL = "../addons/tinymce/tinymce.gzip.php";
function initTinyMCEComplex() {
  tinymce.remove('.tinymce_complex');
  tinymce.init({
    // General options
    theme: "silver",
    branding: false,
    /*skin : "o2k7",
      skin_variant : "silver",*/
    selector: 'textarea.tinymce_complex',
    relative_urls: true,
    remove_script_host: false,
    removed_menuitems: "newdocument",
    valid_elements: "*[*]",

    plugins: 'advlist autolink lists link image charmap preview anchor pagebreak searchreplace wordcount visualblocks visualchars code fullscreen insertdatetime media nonbreaking save table directionality emoticons',
    toolbar1:
        "insertfile undo redo | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image | blocks fontsize",
    toolbar2: "media | forecolor backcolor emoticons",
    image_advtab: true,

    // Theme options
    theme_advanced_buttons1:
        "code,newdocument,|,bold,italic,underline,strikethrough,|,justifyleft,justifycenter,justifyright,justifyfull,styleselect,formatselect,fontselect,fontsizeselect",
    theme_advanced_buttons2:
        "cut,copy,paste,pastetext,pasteword,|,bullist,numlist,|,outdent,indent,|,undo,redo,|,link,unlink,anchor,image,cleanup,|,forecolor,backcolor,removeformat,|,charmap,emotions,iespell,media,|,fullscreen,attribs",
    theme_advanced_buttons3: "",
    theme_advanced_toolbar_location: "top",
    theme_advanced_toolbar_align: "center",

    // Style formats
    style_formats: [
      {title: "Bold text", inline: "b"},
      {title: "Red text", inline: "span", styles: {color: "#ff0000"}},
      {title: "Red header", block: "h1", styles: {color: "#ff0000"}},
      {title: "Example 1", inline: "span", classes: "example1"},
      {title: "Example 2", inline: "span", classes: "example2"},
      {title: "Table styles"},
      {title: "Table row 1", selector: "tr", classes: "tablerow1"},
    ],

    height: "200px",
    width: "100%",
    file_browser_callback: function (field_name, url, type, win) {
      tinymce.activeEditor.windowManager.open(
          {
            title: "My file browser",
            url: "../appCore/addons/mod_media/index_tiny.php" + "?type=" + type,
            width: 800,
            height: 600,
          },
          {
            window: win,
            input: field_name,
          }
      );
    },
  });
}

/**
 * simple init
 */

function initTinyMCESimple(){
  tinymce.remove('.tinymce_simple');
  tinymce.init({
    // General options
    theme: "silver",
    selector: 'textarea.tinymce_simple',
    relative_urls: true,
    remove_script_host: false,

    plugins: 'advlist autolink lists link image charmap preview anchor pagebreak searchreplace wordcount visualblocks visualchars code fullscreen insertdatetime media nonbreaking save table directionality emoticons',
    toolbar1: 'bold italic underline | bullist numlist outdent indent | link image | insertfile | code | upload',
    image_advtab: true,

    theme_advanced_buttons1: "",
    theme_advanced_buttons2: "",
    theme_advanced_buttons3: "",
    theme_advanced_toolbar_location: "top",
    theme_advanced_toolbar_align: "center",

    // Style formats
    style_formats: [
      {title: 'Bold text', inline: 'b'},
      {title: 'Red text', inline: 'span', styles: {color: '#ff0000'}},
      {title: 'Red header', block: 'h1', styles: {color: '#ff0000'}},
      {title: 'Example 1', inline: 'span', classes: 'example1'},
      {title: 'Example 2', inline: 'span', classes: 'example2'},
      {title: 'Table styles'},
      {title: 'Table row 1', selector: 'tr', classes: 'tablerow1'}
    ],


    height: "200px",
    width: "100%",
    //file_browser_callback : 'myFileBrowser'
    file_browser_callback: function (field_name, url, type, win) {
      tinymce.activeEditor.windowManager.open({
        title: "My file browser",
        url: '../appCore/addons/mod_media/index_tiny.php' + "?type=" + type,
        width: 800,
        height: 600,
      }, {
        window: win,
        input: field_name,
      });
    },
  });
}

function initTinyMCEAll() {
  initTinyMCEComplex();
  initTinyMCESimple();
}

document.addEventListener("DOMContentLoaded", () => {
  initTinyMCEAll();
});