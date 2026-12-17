unit cifrado;

interface

function encriptasimple2(S:String):String;
function desencriptasimple2(S:String):String;

implementation

function uencriptasimple2(S : String):String;
 var T:String;
 Begin
    t:=s;
  //Encriptacion Cambio de Chars
  if S='0' Then T:='M';
  if S='1' Then T:='j';
  if S='2' Then T:='y';
  if S='3' Then T:='J';
  if S='4' Then T:='^';
  if S='5' Then T:='v';
  if S='6' Then T:='=';
  if S='7' Then T:='q';
  if S='8' Then T:='g';
  if S='9' Then T:='e';
  if S=':' Then T:='w';
  if S=';' Then T:='/';
  if S='<' Then T:='p';
  if S='=' Then T:='X';
  if S='>' Then T:='`';
  if S='?' Then T:='{';
  if S='@' Then T:='b';
  if S='A' Then T:='?';
  if S='B' Then T:='H';
  if S='C' Then T:='x';
  if S='D' Then T:='\';
  if S='E' Then T:='4';
  if S='F' Then T:='8';
  if S='G' Then T:=']';
  if S='H' Then T:='[';
  if S='I' Then T:='l';
  if S='J' Then T:='f';
  if S='K' Then T:='<';
  if S='L' Then T:='R';
  if S='M' Then T:='z';
  if S='N' Then T:='U';
  if S='O' Then T:='d';
  if S='P' Then T:='}';
  if S='Q' Then T:='W';
  if S='R' Then T:='a';
  if S='S' Then T:='o';
  if S='T' Then T:='u';
  if S='U' Then T:='V';
  if S='V' Then T:='|';
  if S='W' Then T:='~';
  if S='X' Then T:='2';
  if S='Y' Then T:='T';
  if S='Z' Then T:='5';
  if S='[' Then T:='>';
  if S='\' Then T:='Q';
  if S=']' Then T:='I';
  if S='^' Then T:='1';
  if S='_' Then T:='B';
  if S='`' Then T:='C';
  if S='a' Then T:='6';
  if S='b' Then T:='_';
  if S='c' Then T:=':';
  if S='d' Then T:='N';
  if S='e' Then T:='L';
  if S='f' Then T:='F';
  if S='g' Then T:='O';
  if S='h' Then T:='3';
  if S='i' Then T:='0';
  if S='j' Then T:='D';
  if S='k' Then T:='K';
  if S='l' Then T:='h';
  if S='m' Then T:='7';
  if S='n' Then T:=';';
  if S='o' Then T:='k';
  if S='p' Then T:='c';
  if S='q' Then T:='Z';
  if S='r' Then T:='9';
  if S='s' Then T:='A';
  if S='t' Then T:='r';
  if S='u' Then T:='s';
  if S='v' Then T:='t';
  if S='w' Then T:='G';
  if S='x' Then T:='P';
  if S='y' Then T:='i';
  if S='z' Then T:='m';
  if S='{' Then T:='@';
  if S='|' Then T:='Y';
  if S='}' Then T:='S';
  if S='~' Then T:='E';
    uencriptasimple2:=T;
 End;

function udesencriptasimple2(S : String):String;
 var t:String;
 Begin
    T:=s;
  //DesEncriptacion Retorno de Chars
  if S='M' Then T:='0';
  if S='j' Then T:='1';
  if S='y' Then T:='2';
  if S='J' Then T:='3';
  if S='^' Then T:='4';
  if S='v' Then T:='5';
  if S='=' Then T:='6';
  if S='q' Then T:='7';
  if S='g' Then T:='8';
  if S='e' Then T:='9';
  if S='w' Then T:=':';
  if S='/' Then T:=';';
  if S='p' Then T:='<';
  if S='X' Then T:='=';
  if S='`' Then T:='>';
  if S='{' Then T:='?';
  if S='b' Then T:='@';
  if S='?' Then T:='A';
  if S='H' Then T:='B';
  if S='x' Then T:='C';
  if S='\' Then T:='D';
  if S='4' Then T:='E';
  if S='8' Then T:='F';
  if S=']' Then T:='G';
  if S='[' Then T:='H';
  if S='l' Then T:='I';
  if S='f' Then T:='J';
  if S='<' Then T:='K';
  if S='R' Then T:='L';
  if S='z' Then T:='M';
  if S='U' Then T:='N';
  if S='d' Then T:='O';
  if S='}' Then T:='P';
  if S='W' Then T:='Q';
  if S='a' Then T:='R';
  if S='o' Then T:='S';
  if S='u' Then T:='T';
  if S='V' Then T:='U';
  if S='|' Then T:='V';
  if S='~' Then T:='W';
  if S='2' Then T:='X';
  if S='T' Then T:='Y';
  if S='5' Then T:='Z';
  if S='>' Then T:='[';
  if S='Q' Then T:='\';
  if S='I' Then T:=']';
  if S='1' Then T:='^';
  if S='B' Then T:='_';
  if S='C' Then T:='`';
  if S='6' Then T:='a';
  if S='_' Then T:='b';
  if S=':' Then T:='c';
  if S='N' Then T:='d';
  if S='L' Then T:='e';
  if S='F' Then T:='f';
  if S='O' Then T:='g';
  if S='3' Then T:='h';
  if S='0' Then T:='i';
  if S='D' Then T:='j';
  if S='K' Then T:='k';
  if S='h' Then T:='l';
  if S='7' Then T:='m';
  if S=';' Then T:='n';
  if S='k' Then T:='o';
  if S='c' Then T:='p';
  if S='Z' Then T:='q';
  if S='9' Then T:='r';
  if S='A' Then T:='s';
  if S='r' Then T:='t';
  if S='s' Then T:='u';
  if S='t' Then T:='v';
  if S='G' Then T:='w';
  if S='P' Then T:='x';
  if S='i' Then T:='y';
  if S='m' Then T:='z';
  if S='@' Then T:='{';
  if S='Y' Then T:='|';
  if S='S' Then T:='}';
  if S='E' Then T:='~';
    udesencriptasimple2:=T;
 End;

function encriptasimple2(S:String):String;
var T:String; i:Integer;
 Begin
   // Conversion de S en una cadena cifrada
   T:='';
   If Length(S)>0 Then
    begin
      for i:=1 to Length(S) do
        Begin
         T:=T+Uencriptasimple2(Copy(S,i,1));
        End;
    end;
   encriptasimple2:=T;
 End;

function desencriptasimple2(S:String):String;
var T:String; i:Integer;
 Begin
   // Conversion de S en una cadena cifrada
   T:='';
   If Length(S)>0 Then
    begin
      for i:=1 to Length(S) do
        Begin
         T:=T+Udesencriptasimple2(Copy(S,i,1));
        End;
    end;
   desencriptasimple2:=T;
 End;


end.
