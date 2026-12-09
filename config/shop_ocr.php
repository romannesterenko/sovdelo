<?php
return ['pilot_user_id'=>(int)env('SHOP_OCR_PILOT_USER_ID',0),'driver'=>env('SHOP_OCR_DRIVER','disabled'),'ollama_url'=>env('SHOP_OCR_OLLAMA_URL','http://127.0.0.1:11434'),'model'=>env('SHOP_OCR_MODEL','qwen2.5vl:7b'),'openai_key'=>env('SHOP_OCR_OPENAI_KEY'),'openai_model'=>env('SHOP_OCR_OPENAI_MODEL','gpt-4.1-mini')];
