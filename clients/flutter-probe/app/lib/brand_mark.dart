import 'package:flutter/material.dart';
class BrandMark extends StatelessWidget {
 final double size;const BrandMark({super.key,this.size=30});
 @override Widget build(BuildContext context)=>Container(width:size,height:size,decoration:BoxDecoration(color:const Color(0xff78dfb2),borderRadius:BorderRadius.circular(size*.28)),child:Icon(Icons.check_rounded,color:const Color(0xff112b1e),size:size*.76));
}
