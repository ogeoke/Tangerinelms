function ExecuteScript(strId)
{
  switch (strId)
  {
      case "6paj4kYutFS":
        Script1();
        break;
      case "6BQ7NxZJgsP":
        Script2();
        break;
  }
}

function Script1()
{
  sendStatement("initialized", "http://adlnet.gov/expapi/verbs/initialized", "Sample Course 1","https://tangerine365.com/");
}

function Script2()
{
  sendStatement("completed", "http://adlnet.gov/expapi/verbs/completed", "Sample Course 1","https://tangerine365.com/");
}

